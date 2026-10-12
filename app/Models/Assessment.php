<?php

namespace App\Models;

use App\Actions\GenerateTermAssessment;
use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['term_id', 'title', 'instructions', 'passing_score', 'status', 'source_hash', 'generator'])]
class Assessment extends Model
{
    public function lockReason(User $user): ?string
    {
        if (! $this->isPublished() || $this->term === null || ! $this->term->isPublished()) {
            return 'This assessment is not available yet.';
        }

        if (! $user->canAccessTerm($this->term)) {
            return 'Your teacher must unlock this term first.';
        }

        if ($this->term->hasPendingDocumentTopics()) {
            return 'Your administrator must finish preparing and publishing all document categories in this term.';
        }

        $topics = $this->term->publishedTopics();
        if (! $topics->exists() || $this->term->publishedTopics()->whereDoesntHave('progress', fn ($query) => $query
            ->where('user_id', $user->id)->whereNotNull('completed_at'))->exists()) {
            return 'Complete all topics in this term to unlock the assessment.';
        }

        $section = $this->term->sectionCompletion($user);
        if (! $section['ready']) {
            return 'Waiting for your section: '.$section['completed'].' of '.$section['total'].' students have completed this term.';
        }

        if ($this->source_hash !== null && $this->source_hash !== GenerateTermAssessment::sourceHash($this->term)) {
            return 'Your assessment is being updated for the latest lessons.';
        }

        if (! $this->questions()->where('status', ContentStatus::Published->value)->exists()) {
            return 'Assessment questions are not ready yet.';
        }

        if (! config('xplora.assessment.allow_retries') && $this->attempts()->where('user_id', $user->id)->exists()) {
            return 'You have already submitted this assessment.';
        }

        return null;
    }

    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'passing_score' => 'integer',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'assessment_questions')
            ->withPivot(['order', 'points', 'topic_id'])
            ->orderByPivot('order');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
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
