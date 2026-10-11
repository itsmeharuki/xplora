<?php

namespace App\Http\Requests\Auth;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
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
            // School details: every student belongs to exactly one class section.
            'id_number' => ['required', 'string', 'max:30', 'unique:users,id_number'],
            'grade_level' => ['required', 'string', 'max:30', 'exists:sections,grade_level'],
            'section' => [
                'required',
                'string',
                'max:30',
                'exists:sections,name',
                // The chosen section has to belong to the chosen grade level.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $section = is_string($value) ? Section::where('name', $value)->first() : null;

                    if ($section !== null && $section->grade_level !== $this->input('grade_level')) {
                        $fail('That section does not belong to the selected grade level.');
                    }
                },
            ],
        ];
    }

    /**
     * Create a student account awaiting administrator approval.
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
            'approval_status' => ApprovalStatus::Pending,
            'id_number' => $this->string('id_number')->toString(),
            'grade_level' => $this->string('grade_level')->toString(),
            'section' => $this->string('section')->toString(),
        ]);

        return ['user' => $user];
    }
}
