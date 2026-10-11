<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Student,
            'display_name' => fake()->name(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user is a content administrator.
     */
    public function contentAdmin(): static
    {
        return $this->state(fn () => ['role' => Role::ContentAdmin]);
    }

    /**
     * Indicate that the user is a system administrator.
     */
    public function systemAdmin(): static
    {
        return $this->state(fn () => ['role' => Role::SystemAdmin]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['approval_status' => ApprovalStatus::Pending]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['approval_status' => ApprovalStatus::Rejected]);
    }
}
