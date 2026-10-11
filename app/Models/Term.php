<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'order', 'status'])]
class Term extends Model
{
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
