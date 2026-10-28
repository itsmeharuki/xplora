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
     * Rounds played by the mini-game. Each round carries its own kind so a
     * single activity can mix arithmetic, true/false and multiple choice
     * questions generated from the topic's content:
     *
     *   ['type' => 'arithmetic', 'prompt' => '2x + 4 = 10', 'answer' => 3, 'options' => [2, 3, 5]]
     *   ['type' => 'true_false', 'prompt' => 'x² = 49 gives x = 7', 'answer' => 'false', 'options' => ['True', 'False']]
     *   ['type' => 'multiple_choice', 'prompt' => '...', 'answer' => 'Parabola', 'options' => ['Line', 'Parabola']]
     *
     * Legacy rounds without a type are treated as arithmetic.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rounds(): array
    {
        return collect($this->configuration['rounds'] ?? [])
            ->map(fn (array $round) => [
                'type' => $round['type'] ?? 'arithmetic',
                'prompt' => (string) ($round['prompt'] ?? ''),
                'answer' => $round['answer'] ?? null,
                'options' => array_values($round['options'] ?? []),
                'explanation' => $round['explanation'] ?? null,
            ])
            ->all();
    }

    public function passingPercentage(): int
    {
        return (int) ($this->configuration['passing_percentage']
            ?? config('xplora.activity.passing_percentage'));
    }

    public function playRevision(): string
    {
        return hash('sha256', json_encode($this->rounds(), JSON_THROW_ON_ERROR));
    }

    /** @return list<array{round_indexes: list<int>, tiles: list<string>}> */
    public function memoryBoards(): array
    {
        return collect($this->rounds())->chunk(3)->map(fn ($rounds): array => [
            'round_indexes' => array_keys($rounds->all()),
            'tiles' => $rounds->map(function (array $round): string {
                $answer = (string) ($round['answer'] ?? '');
                foreach ($round['options'] as $option) {
                    if (mb_strtolower(trim((string) $option)) === mb_strtolower(trim($answer))) {
                        return (string) $option;
                    }
                }

                return $answer;
            })->shuffle()->values()->all(),
        ])->values()->all();
    }
}
