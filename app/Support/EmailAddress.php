<?php

namespace App\Support;

/**
 * One spelling per address: accounts are stored and looked up in lower case, so Olena@x and olena@x are the same person.
 * App\Models\User applies it on every write; anything that searches users by e-mail must apply it to the input.
 */
final class EmailAddress
{
    /** Anything but a string is returned as is, for validation to refuse. */
    public static function normalize(mixed $email): mixed
    {
        return is_string($email) ? mb_strtolower(trim($email)) : $email;
    }
}
