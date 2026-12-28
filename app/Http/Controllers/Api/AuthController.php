<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\GoogleCallbackRequest;
use App\Http\Requests\Auth\GoogleRedirectRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\EmailAddress;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Modules\Identity\Application\DTOs\MakerProfileData;
use Modules\Identity\Application\Services\AccountService;
use Modules\Identity\Application\Services\MakerProfileService;
use Throwable;

use function Illuminate\Support\defer;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, MakerProfileService $makers, AccountService $accounts): UserResource
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $request->role(),
            'locale' => Locales::current(),
        ]);

        // A maker starts with a draft profile; it becomes public once an administrator approves it
        if ($user->role === Role::Master) {
            $makers->createDraft($user, new MakerProfileData(displayName: $user->name));
        }

        // The account exists already: a mail or queue failure is logged, and the link can be requested in the account
        rescue(fn () => $accounts->sendVerification($user));

        Auth::login($user);
        $this->regenerateSession($request);

        return UserResource::make($user);
    }

    public function login(LoginRequest $request): UserResource
    {
        // Credentials are already checked and the user is signed in by LoginRequest::after()
        $this->regenerateSession($request);

        return UserResource::make(Auth::user());
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /** The answer is the same for known, unknown and recently mailed addresses, so it doesn't reveal accounts. */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        // Runs after the response is sent: hashing the token takes noticeable time for existing accounts only
        defer(fn () => Password::sendResetLink($credentials));

        return response()->json(['message' => __('passwords.sent')]);
    }

    public function resetPassword(ResetPasswordRequest $request, AccountService $accounts): JsonResponse
    {
        // An unknown e-mail gets the same answer as a bad link
        if (! $accounts->resetPassword($request->validated())) {
            throw ValidationException::withMessages(['token' => __('passwords.token')]);
        }

        // Sign this browser out too, or its session would be written back after the rows were deleted
        if ($request->hasSession() && Auth::guard('web')->check()) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => __('passwords.reset')]);
    }

    /** Works without signing in: the link is often opened on another device. */
    public function verifyEmail(VerifyEmailRequest $request, AccountService $accounts): JsonResponse
    {
        $link = $request->validated();

        if (! $accounts->verifyEmail($link['user'], (int) $link['expires'], $link['signature'])) {
            throw ValidationException::withMessages(['signature' => __('auth.verify_link')]);
        }

        return response()->json(['message' => __('auth.verified')]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Under auth:sanctum the default guard is a RequestGuard without logout(),
        // so sign out of the session guard explicitly
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    /** The return address is always GOOGLE_REDIRECT_URI from the config, never one from the request. */
    public function googleRedirect(GoogleRedirectRequest $request): JsonResponse
    {
        return response()->json(['url' => $this->google()->redirect()->getTargetUrl()]);
    }

    public function googleCallback(GoogleCallbackRequest $request): UserResource|JsonResponse
    {
        // The provider's error code is not shown as is: it isn't translated and could be anything
        if ($request->filled('error')) {
            return response()->json(['message' => __('auth.social_failed')], 422);
        }

        try {
            $socialUser = $this->google()->user();
        } catch (Throwable) {
            return response()->json(['message' => __('auth.social_failed')], 422);
        }

        if (! $socialUser->getEmail()) {
            return response()->json(['message' => __('auth.social_no_email')], 422);
        }

        $user = $this->findOrCreateSocialUser($socialUser, 'google');
        if ($user === null) {
            return response()->json(['message' => __('auth.social_unverified')], 409);
        }
        if ($user->isBlocked()) {
            return response()->json(['message' => __('auth.blocked'), 'code' => 'account_blocked'], 403);
        }

        Auth::login($user);
        $this->regenerateSession($request);

        return UserResource::make($user);
    }

    /** Stateless: the SPA keeps no OAuth state in the session between redirect and callback */
    private function google(): AbstractProvider
    {
        $driver = Socialite::driver('google');
        if (! $driver instanceof AbstractProvider) {
            throw new \LogicException('The google driver must be an OAuth 2 provider.');
        }

        return $driver->stateless();
    }

    private function regenerateSession(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
    }

    /**
     * The account linked to this provider identity; else the account with the same e-mail, but only when the
     * provider has verified that e-mail (otherwise anyone could claim someone else's account); else a new buyer.
     * Null when an account with this e-mail exists and the provider can't vouch for the address.
     */
    private function findOrCreateSocialUser(SocialUser $socialUser, string $provider): ?User
    {
        $user = User::query()
            ->where('oauth_provider', $provider)
            ->where('oauth_provider_id', $socialUser->getId())
            ->first();

        if (! $user) {
            $user = User::where('email', EmailAddress::normalize($socialUser->getEmail()))->first();
            if ($user && ! $this->providerVerifiedEmail($socialUser)) {
                return null;
            }
        }

        if (! $user) {
            $user = User::create([
                'name' => $socialUser->getName() ?: $socialUser->getNickname() ?: 'User',
                'email' => $socialUser->getEmail(),
                'email_verified_at' => now(),
                'password' => Hash::make(Str::random(32)),
                'role' => Role::Buyer,
                'oauth_provider' => $provider,
                'oauth_provider_id' => $socialUser->getId(),
            ]);
        } else {
            $user->forceFill([
                'oauth_provider' => $provider,
                'oauth_provider_id' => $socialUser->getId(),
            ])->save();
        }

        return $user;
    }

    /** Google reports it as `email_verified` (OpenID) or `verified_email` (older userinfo API). */
    private function providerVerifiedEmail(SocialUser $socialUser): bool
    {
        $raw = method_exists($socialUser, 'getRaw') ? $socialUser->getRaw() : [];

        return filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
