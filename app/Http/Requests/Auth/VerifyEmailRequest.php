<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** The parameters of the link from the e-mail (App\Support\EmailVerificationLink). */
class VerifyEmailRequest extends FormRequest
{
    /** One answer however much of the link is missing */
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'user' => ['required', 'string', 'uuid'],
            'expires' => ['required', 'integer'],
            'signature' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        // A damaged link is just another bad link
        return ['*' => __('auth.verify_link')];
    }
}
