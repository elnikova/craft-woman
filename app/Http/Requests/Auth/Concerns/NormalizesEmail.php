<?php

namespace App\Http\Requests\Auth\Concerns;

use App\Support\EmailAddress;

/** Rules, credentials and the password broker all see the e-mail the way it is stored. */
trait NormalizesEmail
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }
}
