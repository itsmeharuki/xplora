<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'lesson_id', 'title', 'provider', 'url', 'duration_seconds', 'order', 'status',
    'source', 'external_id', 'thumbnail_url', 'author', 'fetched_at',
])]
class Video extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'duration_seconds' => 'integer',
            'order' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }

    public function isAutoDiscovered(): bool
    {
        return $this->source === 'auto';
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function exceedsLimit(): bool
    {
        return $this->duration_seconds > (int) config('xplora.video.max_duration_seconds');
    }

    public function embedUrl(): string
    {
        if ($this->provider !== 'youtube') {
            return $this->url;
        }

        $videoId = $this->external_id ?: self::extractYoutubeId($this->url);

        return $videoId ? 'https://www.youtube-nocookie.com/embed/'.$videoId : $this->url;
    }

    public function watchUrl(): string
    {
        return $this->provider === 'youtube' && $this->external_id
            ? 'https://www.youtube.com/watch?v='.$this->external_id
            : $this->url;
    }

    /**
     * Pull the video id out of any common YouTube URL shape
     * (watch?v=, youtu.be/, /embed/, /shorts/).
     */
    public static function extractYoutubeId(string $url): ?string
    {
        if (preg_match('~(?:v=|youtu\.be/|/embed/|/shorts/)([A-Za-z0-9_-]{6,})~', $url, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
