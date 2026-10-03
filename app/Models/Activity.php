<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['topic_id', 'type', 'title', 'instructions', 'configuration', 'points', 'order', 'status'])]
class Activity extends Model
{
    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'status' => ContentStatus::class,
            'configuration' => 'array',
            'points' => 'integer',
            'order' => 'integer',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function isPublished(): bool
    {
        return $this->status === ContentStatus::Published;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Published->value);
    }

    /**
     * Rounds used by the number match game: each round is
     * ["prompt" => "2x + 4 = 10", "answer" => 3].
     *
     * @return array<int, array{prompt: string, answer: int|float}>
     */
    public function rounds(): array
    {
        return $this->configuration['rounds'] ?? [];
    }

    public function passingPercentage(): int
    {
        return (int) ($this->configuration['passing_percentage']
            ?? config('xplora.activity.passing_percentage'));
    }
}
