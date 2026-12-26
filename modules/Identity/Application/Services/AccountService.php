<?php

namespace Modules\Identity\Application\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use SensitiveParameter;

/** The user's own account settings, and getting back in with a reset link. */
class AccountService
{
    /** A failed reset always takes this long (microseconds); must exceed one bcrypt check. */
    private const FAILED_RESET_TIME = 1_000_000;

    /** @param array{name?: string, email?: string, locale?: string} $data */
    public function updateProfile(User $user, array $data): User
    {
        $emailChanged = isset($data['email']) && mb_strtolower($data['email']) !== mb_strtolower($user->email);

        $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'locale'])));
        if ($emailChanged) {
            // New address is unconfirmed until verification e-mails exist
            $user->email_verified_at = null;
        }
        $user->save();

        return $user;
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
