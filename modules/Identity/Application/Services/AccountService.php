<?php

namespace Modules\Identity\Application\Services;

use App\Models\User;
use App\Support\EmailVerificationLink;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use SensitiveParameter;

/** The user's own account settings, confirming the e-mail address, and getting back in with a reset link. */
class AccountService
{
    /** A failed reset always takes this long (microseconds); must exceed one bcrypt check. */
    private const FAILED_RESET_TIME = 1_000_000;

    /** Verification e-mails per account and hour: the address may belong to someone else. */
    private const VERIFICATION_EMAILS_PER_HOUR = 5;

    /** @param array{name?: string, email?: string, locale?: string} $data */
    public function updateProfile(User $user, array $data): User
    {
        $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'locale'])));
        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            // Before saving: over the limit the address stays as it was
            $this->countVerificationEmail($user);
            $user->email_verified_at = null;
        }

        DB::transaction(function () use ($user, $emailChanged) {
            $user->save();
            if ($emailChanged) {
                // Written even if it was null when the user was read: the old address may have been confirmed since,
                // and save() skips a value that looks unchanged. The row stays locked until the commit.
                User::query()->whereKey($user->getKey())->update(['email_verified_at' => null]);
            }
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }

    /** Sends the link that confirms the address; does nothing when it is already confirmed. */
    public function sendVerification(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }
        $this->countVerificationEmail($user);
        $user->sendEmailVerificationNotification();
    }

    /**
     * Confirms the address by the link from the e-mail. Opening a valid link again is fine.
     * False for a bad or expired link, and for one sent to an address the user has since changed.
     */
    public function verifyEmail(string $userUuid, int $expires, string $signature): bool
    {
        return DB::transaction(function () use ($userUuid, $expires, $signature) {
            // The lock keeps the address from changing between the check and the save
            $user = User::query()->whereKey($userUuid)->lockForUpdate()->first();
            if ($user === null || ! EmailVerificationLink::isValid($user, $expires, $signature)) {
                return false;
            }
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            return true;
        });
    }

    /** @throws ThrottleRequestsException answered with a 429 (bootstrap/app.php) */
    private function countVerificationEmail(User $user): void
    {
        $key = 'verification-email:'.$user->uuid;
        // Count first, then compare: parallel requests each get their own number
        if (RateLimiter::hit($key, 3600) > self::VERIFICATION_EMAILS_PER_HOUR) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }
    }

    /**
     * Changes the password, cancels a reset link sent earlier and signs the user out everywhere
     * except the current session (null: everywhere).
     */
    public function changePassword(User $user, #[SensitiveParameter] string $password, ?string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId) {
            // Saving first locks the user row, so a reset running in parallel waits and then finds its token gone
            $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
            $user->save();

            Password::deleteToken($user);
            $this->dropSessions($user, except: $currentSessionId);
            $user->tokens()->delete();
        });
    }

    /**
     * Sets a new password by the token from the e-mail and signs the user out everywhere.
     * False for a bad, used or expired token and for an unknown e-mail alike: only an existing token
     * is checked against its hash, so without the time box the delay would tell them apart.
     *
     * Password::reset() is not used: it checks the token without a lock, and sleeps in a time box of its own.
     *
     * @param  array{token: string, email: string, password: string}  $credentials
     */
    public function resetPassword(#[SensitiveParameter] array $credentials): bool
    {
        return (new Timebox)->call(function (Timebox $timebox) use ($credentials) {
            $user = Password::getUser($credentials);

            // No lock before this point: failed attempts for a known e-mail would queue up and reveal it by the delay
            if (! $user instanceof User || ! Password::tokenExists($user, $credentials['token'])) {
                return false;
            }
            if (! $this->consumeResetToken($user, $credentials['token'], $credentials['password'])) {
                return false;
            }
            $timebox->returnEarly();

            return true;
        }, self::FAILED_RESET_TIME);
    }

    /** False when the token was used or cancelled by a parallel request after it was first checked. */
    private function consumeResetToken(User $user, #[SensitiveParameter] string $token, #[SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($user, $token, $password) {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if ($locked === null || ! Password::tokenExists($locked, $token)) {
                return false;
            }
            // Deletes the token too, before the lock is released
            $this->changePassword($locked, $password, null);

            return true;
        });
    }

    public function dropSessions(User $user, ?string $except = null): void
    {
        DB::table('sessions')
            ->where('user_id', $user->uuid)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->delete();
    }
}
