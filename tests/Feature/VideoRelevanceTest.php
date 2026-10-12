<?php

namespace Tests\Feature;

use App\Actions\DiscoverLessonVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class VideoRelevanceTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function results(array $videos): string
    {
        $items = array_map(fn (array $video): array => ['videoRenderer' => [
            'videoId' => $video['id'], 'title' => ['simpleText' => $video['title']],
            'lengthText' => ['simpleText' => $video['duration'] ?? '3:00'],
            'descriptionSnippet' => ['runs' => [['text' => $video['description'] ?? '']]],
        ]], $videos);

        return '<script>var ytInitialData = '.json_encode(['contents' => ['items' => $items]]).';</script>';
    }

    public function test_auto_discovery_rejects_unrelated_math_entertainment_and_unverified_duration(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Linear equations', 'short_description' => 'Solving for an unknown variable', 'learning_objective' => 'Balance both sides']);
        $lesson = $topic->lesson()->create(['title' => 'Linear equations', 'introduction' => 'Isolate the variable', 'status' => 'published']);
        Http::preventStrayRequests();
        Http::fake(['www.youtube.com/*' => Http::response($this->results([
            ['id' => 'random', 'title' => 'Linear equations music video'],
            ['id' => 'unrelated', 'title' => 'Geometry math lesson'],
            ['id' => 'long', 'title' => 'Linear equations math', 'duration' => '30:00'],
            ['id' => 'live', 'title' => 'Linear equations math', 'duration' => 'LIVE'],
            ['id' => 'correct', 'title' => 'Linear equations explained', 'description' => 'Isolate the variable and balance both sides.'],
        ]))]);

        $video = app(DiscoverLessonVideo::class)->handle($lesson, 'funny cats');

        $this->assertSame('correct', $video?->external_id);
        $this->assertDatabaseCount('videos', 1);
        Http::assertSent(fn ($request): bool => str_contains($request['search_query'], 'Linear equations')
            && str_contains($request['search_query'], 'Solving for an unknown variable')
            && str_contains($request['search_query'], 'Isolate the variable')
            && str_contains($request['search_query'], 'mathematics'));
    }

    public function test_no_relevant_candidate_leaves_the_lesson_without_an_automatic_video(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Quadratic equations']);
        $lesson = $topic->lesson()->create(['title' => 'Quadratic equations', 'status' => 'published']);
        Http::fake(['www.youtube.com/*' => Http::response($this->results([
            ['id' => 'random', 'title' => 'Popular video'],
            ['id' => 'wrongmath', 'title' => 'Linear equations algebra lesson'],
        ]))]);

        $this->assertNull(app(DiscoverLessonVideo::class)->handle($lesson));
        $this->assertDatabaseCount('videos', 0);
        Http::assertSentCount(1);
    }
}
