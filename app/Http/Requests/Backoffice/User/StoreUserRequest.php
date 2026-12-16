<?php

namespace App\Http\Requests\Backoffice\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'role' => ['nullable', 'string', Rule::in([User::ROLE_CUSTOMER, User::ROLE_ADMIN])],
            'is_verified' => ['nullable', 'boolean'],
        ];
    }
}
