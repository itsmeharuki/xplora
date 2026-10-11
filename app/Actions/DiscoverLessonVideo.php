<?php

namespace App\Actions;

use App\Models\Lesson;
use App\Models\Video;
use App\Services\YouTube\YouTubeSearch;
use Throwable;

/**
 * Finds a suitable YouTube clip for a lesson and stores it as the lesson's
 * embedded video. The query is built from the topic's own title, objective
 * and vocabulary so the result is relevant to what the teacher assigned.
 */
class DiscoverLessonVideo
{
    public function __construct(private readonly YouTubeSearch $search) {}

    public function handle(Lesson $lesson, ?string $query = null): ?Video
    {
        if (! config('xplora.youtube.enabled')) {
            return null;
        }

        try {
            $query ??= $this->buildQuery($lesson);
            $results = $this->search->search($query);

            $best = $this->pick($results);

            if ($best === null) {
                return null;
            }

            if (! $lesson->exists) {
                $lesson->save();
            }

            return $this->store($lesson, $best);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Prefer the first clip that fits the configured length budget.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return array<string, mixed>|null
     */
    private function pick(array $results): ?array
    {
        if ($results === []) {
            return null;
        }

        $max = (int) config('xplora.youtube.max_duration_seconds');

        $withDuration = array_filter($results, fn (array $video) => ($video['duration_seconds'] ?? 0) > 0);
        $short = array_filter($withDuration, fn (array $video) => $video['duration_seconds'] <= $max);

        $pool = $short !== [] ? $short : ($withDuration !== [] ? $withDuration : $results);

        return reset($pool) ?: null;
    }

    /**
     * @param  array<string, mixed>  $best
     */
    private function store(Lesson $lesson, array $best): Video
    {
        $video = $lesson->videos()->first();

        $payload = [
            'title' => $best['title'],
            'provider' => 'youtube',
            'url' => $best['url'],
            'duration_seconds' => (int) $best['duration_seconds'],
            'external_id' => $best['id'],
            'thumbnail_url' => $best['thumbnail'],
            'author' => $best['author'],
            'source' => 'auto',
            'fetched_at' => now(),
            'order' => 0,
            'status' => $lesson->status->value,
        ];

        if ($video !== null) {
            $video->update($payload);

            return $video;
        }

        return $lesson->videos()->create($payload);
    }

    public function buildQuery(Lesson $lesson): string
    {
        $topic = $lesson->topic;

        if ($topic === null) {
            return $lesson->title.' math lesson';
        }

        $parts = array_filter([
            $topic->title,
            $topic->learning_objective,
        ]);

        $query = trim(implode(' ', $parts));
        $query = mb_substr($query, 0, 120);

        return $query !== '' ? $query : $topic->title.' math lesson';
    }
}
