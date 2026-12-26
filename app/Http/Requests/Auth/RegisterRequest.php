<?php

namespace App\Http\Requests\Auth;

use App\Enums\Role;
use App\Http\Requests\Auth\Concerns\NormalizesEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use NormalizesEmail;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            // An administrator cannot be created through registration
            'role' => ['sometimes', Rule::enum(Role::class)->only([Role::Buyer, Role::Master])],
        ];
    }

    public function role(): Role
    {
        return Role::tryFrom((string) $this->validated('role')) ?? Role::Buyer;
    }
}
