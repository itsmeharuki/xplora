<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One hand-drawn notebook page per student, per topic. The drawing is a
 * PNG data URL so it can be re-opened and edited any number of times.
 */
#[Fillable(['user_id', 'topic_id', 'drawing'])]
class TopicNote extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function hasDrawing(): bool
    {
        return is_string($this->drawing) && str_starts_with($this->drawing, 'data:image/');
    }
}
