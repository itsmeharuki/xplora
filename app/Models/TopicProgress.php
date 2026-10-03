<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'topic_id', 'started_at', 'lesson_viewed_at',
    'evaluation_completed_at', 'activity_completed_at', 'completed_at',
    'best_score', 'activity_best_score', 'attempts_count', 'last_activity_at',
])]
class TopicProgress extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'lesson_viewed_at' => 'datetime',
            'evaluation_completed_at' => 'datetime',
            'activity_completed_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'best_score' => 'integer',
            'activity_best_score' => 'integer',
            'attempts_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
