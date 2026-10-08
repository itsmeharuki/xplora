<?php

namespace App\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'string', Rule::in(config('xplora.avatars'))],
            'email' => [
                'nullable',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($this->user()->id),
            ],
            'grade_level' => ['nullable', 'string', 'max:30'],
            // Deliberately absent: a section decides which teacher can see a
            // student, so only an administrator may change it.
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.in' => 'Choose one of the available avatars.',
            'email.unique' => 'That email is already used by another account.',
        ];
    }
}
