<?php

namespace Modules\Identity\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Support\EmailAddress;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Application\Services\AccountService;

/** /me/account — the signed-in user's own settings. */
class MyAccountController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function update(Request $request): UserResource
    {
        $user = $request->user();
        if ($request->has('email')) {
            $request->merge(['email' => EmailAddress::normalize($request->input('email'))]);
        }
        $emailChanged = $request->has('email') && $request->input('email') !== $user->email;

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'locale' => ['sometimes', Rule::in(Locales::SUPPORTED)],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->uuid, 'uuid')],
            // Changing the e-mail changes how you sign in, so it needs the password
            'current_password' => [$emailChanged ? 'required' : 'nullable', 'string', 'current_password:web'],
        ]);

        return UserResource::make($this->accounts->updateProfile($user, $data)->load('makerProfile'));
    }

    /** Sends the confirmation link again. The user comes back too: the address may be confirmed already. */
    public function sendVerification(Request $request): UserResource
    {
        $user = $request->user();
        $this->accounts->sendVerification($user);

        return UserResource::make($user->load('makerProfile'));
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(8)],
        ]);

        $this->accounts->changePassword($request->user(), $data['password'], $request->hasSession() ? $request->session()->getId() : null);

        return response()->json(['message' => __('auth.password_changed')]);
    }
}
