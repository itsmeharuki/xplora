<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'term_id', 'title', 'slug', 'short_description', 'learning_objective',
    'estimated_minutes', 'order', 'status', 'document', 'authoring_mode',
])]
class Topic extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'estimated_minutes' => 'integer',
            'order' => 'integer',
            'document' => 'array',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    public function lesson(): HasOne
    {
        return $this->hasOne(Lesson::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->where('assessment_only', false);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(TopicProgress::class);
    }

    public function publishedLesson(): ?Lesson
    {
        return $this->lessons()
            ->where('status', ContentStatus::Published->value)
            ->with(['sections' => fn ($q) => $q->orderBy('order'), 'videos' => fn ($q) => $q->where('status', ContentStatus::Published->value)->orderBy('order')])
            ->orderBy('order')
            ->first();
    }

    public function publishedEvaluation(): ?Evaluation
    {
        if ($this->relationLoaded('evaluations')) {
            return $this->evaluations
                ->filter(fn (Evaluation $evaluation) => $evaluation->isPublished())
                ->sortBy('id')
                ->first();
        }

        return $this->evaluations()
            ->where('status', ContentStatus::Published->value)
            ->orderBy('id')
            ->first();
    }

    public function publishedActivity(): ?Activity
    {
        if ($this->relationLoaded('activities')) {
            return $this->activities
                ->filter(fn (Activity $activity) => $activity->isPublished())
                ->sortBy('order')
                ->first();
        }

        return $this->activities()
            ->where('status', ContentStatus::Published->value)
            ->orderBy('order')
            ->first();
    }

    public function isPublished(): bool
    {
        return $this->status === ContentStatus::Published;
    }

    public function isManuallyAuthored(): bool
    {
        return $this->authoring_mode === 'manual';
    }

    public function quizLockReason(User $user): ?string
    {
        $progress = $this->progress()->where('user_id', $user->id)->first();
        if ($this->publishedLesson() !== null && $progress?->lesson_viewed_at === null) {
            return 'Read the lesson before starting the topic quiz.';
        }
        if ($this->publishedActivity() !== null && $progress?->activity_completed_at === null) {
            return 'Complete the practice game before starting the topic quiz.';
        }

        return null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Published->value);
    }
}
