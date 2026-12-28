<?php

namespace App\Support;

use App\Models\User;

/**
 * The link that confirms an e-mail address. Nothing is stored: the signature covers the user, the address
 * and the expiry time, so a link stops working once the user changes the address.
 */
final class EmailVerificationLink
{
    public const HOURS = 24;

    /** SPA page in the reader's language (English pages live under /en) */
    public static function url(User $user): string
    {
        $locale = $user->preferredLocale();
        $prefix = $locale === Locales::DEFAULT ? '' : '/'.$locale;

        return rtrim((string) config('app.url'), '/').$prefix.'/verify-email?'.http_build_query(self::parameters($user));
    }

    /** @return array{user: string, expires: int, signature: string} */
    public static function parameters(User $user): array
    {
        $expires = now()->addHours(self::HOURS)->getTimestamp();

        return ['user' => $user->uuid, 'expires' => $expires, 'signature' => self::sign($user, $expires)];
    }

    public static function isValid(User $user, int $expires, string $signature): bool
    {
        return hash_equals(self::sign($user, $expires), $signature) && $expires > now()->getTimestamp();
    }

    private static function sign(User $user, int $expires): string
    {
        return hash_hmac('sha256', implode('|', ['verify-email', $user->uuid, $user->email, $expires]), (string) config('app.key'));
    }
}
