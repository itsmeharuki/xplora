<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lesson_id', 'title', 'provider', 'url', 'duration_seconds', 'order', 'status'])]
class Video extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'duration_seconds' => 'integer',
            'order' => 'integer',
        ];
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

        $id = parse_url($this->url, PHP_URL_QUERY);
        parse_str((string) $id, $query);
        $videoId = $query['v'] ?? basename(parse_url($this->url, PHP_URL_PATH) ?: '');

        return $videoId ? 'https://www.youtube-nocookie.com/embed/'.$videoId : $this->url;
    }
}
