<?php

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\Topic;
use App\Services\Ai\GradeTenMathematicsContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class GradeTenLessonVideoSeeder extends Seeder
{
    public function run(): void
    {
        $videos = $this->catalog();
        $expected = [];
        foreach (GradeTenMathematicsContent::curriculum() as $term => $modules) {
            foreach ($modules as $module) {
                $expected[$module['key']] = ['term' => $term, 'slug' => Str::slug($module['title']), 'title' => $module['title']];
            }
        }
        if (count($videos) !== count($expected) || count(array_unique(array_column($videos, 'topic_key'))) !== count($expected)) {
            throw new RuntimeException('The video catalog must cover every curriculum topic exactly once.');
        }
        foreach ($videos as $video) {
            $topic = $expected[$video['topic_key'] ?? ''] ?? null;
            $id = $video['external_id'] ?? '';
            if ($topic === null || $topic['term'] !== ($video['term'] ?? null)
                || $topic['slug'] !== ($video['topic_slug'] ?? null) || $topic['title'] !== ($video['topic_title'] ?? null)
                || ! is_string($id) || preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) !== 1
                || ($video['url'] ?? null) !== 'https://www.youtube.com/watch?v='.$id
                || ($video['thumbnail_url'] ?? null) !== 'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg'
                || ($video['playability_status'] ?? null) !== 'OK' || ($video['embeddable'] ?? null) !== true
                || ! is_int($video['duration_seconds'] ?? null) || $video['duration_seconds'] < 60 || $video['duration_seconds'] > 1500
                || trim($video['title'] ?? '') === '' || mb_strlen($video['title']) > 120
                || trim($video['author'] ?? '') === '' || ! Carbon::hasFormatWithModifiers($video['verified_at'] ?? '', 'Y-m-d\TH:i:s.uP')) {
                throw new RuntimeException('Invalid or unverified curriculum video: '.($video['topic_key'] ?? 'unknown'));
            }
        }
        DB::transaction(function () use ($videos): void {
            foreach ($videos as $video) {
                $topic = Topic::where('slug', $video['topic_slug'])
                    ->whereHas('term', fn ($query) => $query->where('slug', 'term-'.$video['term']))->firstOrFail();
                $lesson = $topic->publishedLesson();
                if ($lesson === null || ! $topic->isPublished()) {
                    throw new RuntimeException('Publish the lesson before attaching its video: '.$topic->title);
                }
                Lesson::whereKey($lesson->id)->lockForUpdate()->firstOrFail();
                $existing = $lesson->videos()->where('provider', 'youtube')->where('external_id', $video['external_id'])->first();
                $attributes = [
                    'title' => $video['title'], 'url' => $video['url'], 'duration_seconds' => $video['duration_seconds'],
                    'thumbnail_url' => $video['thumbnail_url'], 'author' => $video['author'],
                    'fetched_at' => Carbon::parse($video['verified_at']), 'status' => ContentStatus::Published,
                ];
                if ($existing !== null) {
                    $existing->update($attributes);
                } else {
                    $lesson->videos()->create([
                        ...$attributes, 'provider' => 'youtube', 'external_id' => $video['external_id'],
                        'source' => 'auto', 'order' => (int) $lesson->videos()->max('order') + 1,
                    ]);
                }
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function catalog(): array
    {
        return json_decode(file_get_contents(__DIR__.'/GradeTenLessonVideos.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
