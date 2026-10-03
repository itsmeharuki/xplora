<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['username', 'email', 'password', 'role', 'display_name', 'avatar', 'grade_level', 'section'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function evaluationAttempts(): HasMany
    {
        return $this->hasMany(EvaluationAttempt::class);
    }

    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function topicProgress(): HasMany
    {
        return $this->hasMany(TopicProgress::class);
    }

    public function isContentAdmin(): bool
    {
        return $this->role->canManageContent();
    }

    public function isSystemAdmin(): bool
    {
        return $this->role->canManageSystem();
    }

    public function displayName(): string
    {
        return $this->display_name ?: $this->username;
    }
}
