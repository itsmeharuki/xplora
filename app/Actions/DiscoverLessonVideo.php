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
            $query = $this->buildQuery($lesson).($query ? ' '.mb_substr($query, 0, 120) : '');
            $results = $this->search->search($query);

            $best = $this->pick($results, $lesson);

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
    private function pick(array $results, Lesson $lesson): ?array
    {
        if ($results === []) {
            return null;
        }

        $max = (int) config('xplora.youtube.max_duration_seconds');

        $keywords = $this->keywords($lesson->topic?->title.' '.$lesson->title);
        $context = $this->keywords($lesson->topic?->short_description.' '.$lesson->topic?->learning_objective.' '.$lesson->introduction);
        $ranked = [];
        foreach ($results as $video) {
            $text = mb_strtolower(($video['title'] ?? '').' '.($video['description'] ?? ''));
            $duration = (int) ($video['duration_seconds'] ?? 0);
            if ($duration <= 0 || $duration > $max
                || ! preg_match('/\b(math(?:ematics)?|algebra|geometry|trigonometry|calculus|statistics|arithmetic|equations?|fractions?|polynomials?|probability|integers?|ratios?|quadratic|logarithms?|functions?|percentages?|derivatives?|vectors?)\b/u', $text)
                || preg_match('/\b(prank|gameplay|gaming|music video|trailer|vlog|reaction|lyrics)\b/u', $text)) {
                continue;
            }
            $words = $this->keywords($text);
            $matched = count(array_intersect($keywords, $words));
            if ($keywords === [] || $matched < min(2, count($keywords))) {
                continue;
            }
            $ranked[] = ['video' => $video, 'score' => $matched * 5 + count(array_intersect($context, $words))];
        }
        usort($ranked, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $ranked[0]['video'] ?? null;
    }

    /** @return list<string> */
    private function keywords(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['the', 'and', 'for', 'with', 'from', 'this', 'that', 'how', 'learn', 'lesson', 'topic', 'introduction', 'intro', 'understand', 'math', 'mathematics', 'explained', 'solve', 'solving', 'using', 'about', 'basic', 'basics'];

        return array_values(array_unique(array_map(fn (string $word): string => rtrim($word, 's'),
            array_filter($words, fn (string $word): bool => mb_strlen($word) > 2 && ! in_array($word, $stop, true)))));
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

        if ($topic->document !== null) {
            $text = $lesson->sections()->orderBy('order')->limit(8)->pluck('body')->implode(' ');
            foreach (['abstract algebra', 'linear algebra', 'quadratic equations', 'linear equations', 'polynomials', 'fractions', 'geometry', 'trigonometry', 'calculus', 'statistics'] as $concept) {
                if (mb_stripos($text, $concept) !== false) {
                    return $concept.' mathematics lesson tutorial';
                }
            }

            return preg_replace('/\s*[—-]\s*Part\s+\d+$/u', '', $topic->title).' mathematics lesson tutorial';
        }

        $parts = array_filter([
            $topic->title,
            $lesson->title,
            $topic->short_description,
            $topic->learning_objective,
            $lesson->introduction,
        ]);

        $query = trim(implode(' ', $parts));
        $query = mb_substr(strip_tags($query), 0, 400).' mathematics lesson tutorial';

        return $query !== '' ? $query : $topic->title.' math lesson';
    }
}
