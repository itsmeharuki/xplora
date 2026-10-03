<?php

namespace App\Http\Requests\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash', 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'display_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Create a new user and log them in.
     *
     * @return array{user: User}
     */
    public function save(): array
    {
        $user = User::create([
            'username' => $this->string('username')->toString(),
            'email' => $this->input('email') ?: null,
            'display_name' => $this->input('display_name') ?: null,
            'password' => Hash::make($this->string('password')->toString()),
            'role' => Role::Student,
        ]);

        Auth::login($user);

        $this->session()->regenerate();

        return ['user' => $user];
    }
}
