<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ContentStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'order', 'status'])]
class Term extends Model
{
    /** @return array{completed: int, total: int, ready: bool} */
    public function sectionCompletion(User $student): array
    {
        return $this->completionFor($student->section, $student->grade_level);
    }

    /** @return array{completed: int, total: int, ready: bool} */
    public function sectionExamCompletion(Section $section): array
    {
        return $this->completionFor($section->name, $section->grade_level);
    }

    /** @return array{completed: int, total: int, ready: bool} */
    private function completionFor(?string $section, ?string $gradeLevel): array
    {
        $topicIds = $this->publishedTopics()->pluck('id');
        $students = User::where('role', Role::Student->value)
            ->where('approval_status', ApprovalStatus::Approved->value)
            ->where('section', $section)
            ->where('grade_level', $gradeLevel);
        $total = $section === null ? 0 : (clone $students)->count();
        $completed = $topicIds->isEmpty() ? 0 : (clone $students)
            ->whereHas('topicProgress', fn ($query) => $query->whereIn('topic_id', $topicIds)
                ->whereNotNull('completed_at'), '=', $topicIds->count())->count();

        return ['completed' => $completed, 'total' => $total, 'ready' => $total > 0 && $completed === $total && ! $this->hasPendingDocumentTopics()];
    }

    public function hasPendingDocumentTopics(): bool
    {
        return $this->topics()->whereNotNull('document')->where('status', ContentStatus::Draft->value)->exists();
    }

    public function unlockedSections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'section_term')->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'order' => 'integer',
        ];
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function publishedTopics(): HasMany
    {
        return $this->topics()->where('status', ContentStatus::Published->value);
    }

    public function publishedAssessment(): ?Assessment
    {
        if ($this->relationLoaded('assessments')) {
            return $this->assessments
                ->filter(fn (Assessment $assessment) => $assessment->isPublished())
                ->sortBy('id')
                ->first();
        }

        return $this->assessments()
            ->where('status', ContentStatus::Published->value)
            ->orderBy('id')
            ->first();
    }

    public function isPublished(): bool
    {
        return $this->status === ContentStatus::Published;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Published->value);
    }
}
