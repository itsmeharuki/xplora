<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['username', 'email', 'password', 'role', 'display_name', 'avatar', 'grade_level', 'section', 'id_number', 'approval_status'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'approval_status' => ApprovalStatus::Approved->value,
    ];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'approval_status' => ApprovalStatus::class,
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

    /** Sections this teacher is assigned to handle. */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'teacher_sections', 'teacher_id', 'section_id')
            ->withTimestamps();
    }

    public function isContentAdmin(): bool
    {
        return $this->role->canManageContent();
    }

    public function isApproved(): bool
    {
        return $this->approval_status === ApprovalStatus::Approved;
    }

    public function isSystemAdmin(): bool
    {
        return $this->role->canManageSystem();
    }

    public function isTeacher(): bool
    {
        return $this->role->isTeacher();
    }

    /**
     * Only enrolled students take the quizzes. Administrators author and
     * review content, teachers review their classes, and neither of them
     * sits the tests themselves. Kept as an explicit rule so the intent is
     * obvious at every call site instead of being spread across policies.
     */
    public function canTakeQuizzes(): bool
    {
        return $this->role === Role::Student;
    }

    public function canAccessTerm(Term $term): bool
    {
        if (! $this->canTakeQuizzes()) {
            return true;
        }

        if ($this->section === null) {
            return false;
        }

        return $term->relationLoaded('unlockedSections')
            ? $term->unlockedSections->contains('name', $this->section)
            : $term->unlockedSections()->where('name', $this->section)->exists();
    }

    /** Section names this teacher handles, used to scope their student list. */
    public function sectionNames(): array
    {
        return $this->sections()->pluck('name')->all();
    }

    public function displayName(): string
    {
        return $this->display_name ?: $this->username;
    }
}
