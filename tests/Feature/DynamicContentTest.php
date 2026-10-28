<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class DynamicContentTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeContentAdmin()
    {
        $admin = $this->makeStudent(['username' => 'generator']);
        $admin->update(['role' => Role::ContentAdmin]);

        return $admin;
    }

    /**
     * A trimmed-down YouTube results page: the scraper only needs the
     * embedded ytInitialData JSON with a videoRenderer inside.
     */
    private function youtubeHtml(): string
    {
        $data = [
            'contents' => [
                'items' => [
                    [
                        'videoRenderer' => [
                            'videoId' => 'abc123XYZ',
                            'title' => ['runs' => [['text' => 'Linear equations explained']]],
                            'ownerText' => ['runs' => [['text' => 'Math Channel']]],
                            'lengthText' => ['simpleText' => '8:30'],
                            'thumbnail' => ['thumbnails' => [['url' => 'https://i.ytimg.com/vi/abc123XYZ/hqdefault.jpg']]],
                        ],
                    ],
                ],
            ],
        ];

        return '<html><body><script>var ytInitialData = '.json_encode($data).';</script></body></html>';
    }

    public function test_saving_a_lesson_without_a_url_auto_discovers_a_youtube_video(): void
    {
        Http::fake(['www.youtube.com/*' => Http::response($this->youtubeHtml(), 200)]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs($this->makeContentAdmin());

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Start with 6 + 7 = 13.']],
            'auto_video' => true,
        ])->assertRedirect();

        $video = $topic->lesson()->first()->videos()->first();

        $this->assertNotNull($video, 'A video should have been discovered');
        $this->assertSame('abc123XYZ', $video->external_id);
        $this->assertSame('auto', $video->source);
        $this->assertSame('youtube', $video->provider);
        $this->assertSame(510, $video->duration_seconds);
        $this->assertStringContainsString('youtube-nocookie.com/embed/abc123XYZ', $video->embedUrl());
    }

    public function test_saving_a_manual_youtube_url_records_the_video_id(): void
    {
        Http::fake();

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs($this->makeContentAdmin());

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Manual lesson',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Concept', 'body' => 'Body text.']],
            'video_url' => 'https://www.youtube.com/watch?v=manual123',
            'video_duration_seconds' => 120,
            'auto_video' => false,
        ])->assertRedirect();

        $video = $topic->lesson()->first()->videos()->first();

        $this->assertSame('manual', $video->source);
        $this->assertSame('manual123', $video->external_id);
    }

    public function test_a_topic_gets_a_game_generated_from_its_content(): void
    {
        config(['xplora.ai.enabled' => false]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $this->makeNumericQuestion($topic, '7', ['prompt' => 'What is 3 + 4?']);
        $this->makeTrueFalseQuestion($topic, 'true', ['prompt' => 'A triangle has three sides.']);

        $this->actingAs($this->makeContentAdmin());

        $this->post("/admin/topics/{$topic->id}/activity/generate")->assertRedirect();

        $activity = $topic->activities()->first();

        $this->assertInstanceOf(Activity::class, $activity);
        $this->assertSame('mixed', $activity->type->value);
        $this->assertNotEmpty($activity->rounds());

        $types = collect($activity->rounds())->pluck('type')->unique()->values()->all();

        $this->assertContains('arithmetic', $types);
        $this->assertContains('true_false', $types);
    }

    public function test_activity_is_generated_automatically_when_a_lesson_is_saved(): void
    {
        Http::fake();

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs($this->makeContentAdmin());

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Auto lesson',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Add 8 + 5 to begin.']],
            'auto_video' => false,
        ])->assertRedirect();

        $this->assertNotNull($topic->activities()->first(), 'A practice game should be generated');
    }

    public function test_mixed_rounds_are_graded_by_type(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $topic->activities()->create([
            'type' => 'mixed',
            'title' => 'Mixed challenge',
            'instructions' => 'Answer everything.',
            'configuration' => [
                'passing_percentage' => 60,
                'rounds' => [
                    ['type' => 'arithmetic', 'prompt' => '2 + 2', 'answer' => 4, 'options' => [3, 4, 5, 6]],
                    ['type' => 'true_false', 'prompt' => 'A triangle has 3 sides.', 'answer' => 'true', 'options' => ['True', 'False']],
                    ['type' => 'multiple_choice', 'prompt' => 'Shape of y = x²?', 'answer' => 'Parabola', 'options' => ['Line', 'Parabola']],
                ],
            ],
            'points' => 3,
            'order' => 0,
            'status' => ContentStatus::Published->value,
        ]);

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->postJson("/learn/{$term->slug}/{$topic->slug}/activity", [
            'answers' => ['0' => 4, '1' => 'True', '2' => 'Parabola'],
        ])->assertOk()
            ->assertJsonPath('result.score', 3)
            ->assertJsonPath('result.percentage', 100)
            ->assertJsonPath('result.correct.1', true);

        // A wrong true/false answer must be marked incorrect.
        $this->postJson("/learn/{$term->slug}/{$topic->slug}/activity", [
            'answers' => ['0' => 4, '1' => 'False', '2' => 'Parabola'],
        ])->assertOk()
            ->assertJsonPath('result.score', 2)
            ->assertJsonPath('result.correct.1', false);
    }

    public function test_a_student_can_save_and_reload_a_topic_notebook(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $drawing = 'data:image/png;base64,'.base64_encode('notebook-bytes');

        $this->put("/learn/{$term->slug}/{$topic->slug}/note", ['drawing' => $drawing])
            ->assertRedirect();

        $this->assertDatabaseHas('topic_notes', [
            'user_id' => $student->id,
            'topic_id' => $topic->id,
        ]);

        $this->get("/learn/{$term->slug}/{$topic->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Learning/Topic')
                ->where('note.drawing', $drawing)
                ->has('lesson.videos'));
    }

    public function test_publishing_a_topic_also_publishes_its_video(): void
    {
        config(['xplora.ai.pipeline' => false]);
        Http::fake(['www.youtube.com/*' => Http::response($this->youtubeHtml(), 200)]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['title' => 'Linear equations', 'status' => 'draft']);
        $admin = $this->makeContentAdmin();
        $this->actingAs($admin);

        // Saved while the topic is still a draft: the video starts as draft.
        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Draft lesson',
            'status' => ContentStatus::Draft->value,
            'sections' => [['title' => 'Concept', 'body' => 'Body text.']],
            'auto_video' => true,
        ])->assertRedirect();

        $this->assertSame('draft', $topic->lesson()->first()->videos()->first()->status->value);

        $this->patch("/admin/topics/{$topic->id}/status", ['status' => ContentStatus::Published->value])
            ->assertRedirect();

        $this->assertSame('published', $topic->lesson()->first()->videos()->first()->status->value);

        // And the student now actually sees the embedded video.
        $this->actingAs($this->unlockTermsFor($this->makeStudent()));

        $this->get("/learn/{$term->slug}/{$topic->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Learning/Topic')
                ->has('lesson.videos', 1));
    }

    public function test_topic_editor_exposes_the_generated_game_and_discovered_video(): void
    {
        config(['xplora.ai.enabled' => false]);
        Http::fake(['www.youtube.com/*' => Http::response($this->youtubeHtml(), 200)]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs($this->makeContentAdmin());

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Start with 6 + 7 = 13.']],
            'auto_video' => true,
        ])->assertRedirect();

        $this->get("/admin/topics/{$topic->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/TopicEditor')
                ->where('lesson.video.source', 'auto')
                ->where('lesson.video.external_id', 'abc123XYZ')
                ->has('activity')
                ->has('activity.rounds')
                ->where('activity.generator', 'rule_based'));
    }

    public function test_the_student_topic_page_exposes_round_types_for_the_game(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $topic->activities()->create([
            'type' => 'mixed',
            'title' => 'Mixed challenge',
            'instructions' => 'Answer everything.',
            'configuration' => [
                'passing_percentage' => 60,
                'rounds' => [
                    ['type' => 'true_false', 'prompt' => 'A triangle has 3 sides.', 'answer' => 'true', 'options' => ['True', 'False']],
                ],
            ],
            'points' => 1,
            'order' => 0,
            'status' => ContentStatus::Published->value,
        ]);

        $this->actingAs($this->unlockTermsFor($this->makeStudent()));

        $this->get("/learn/{$term->slug}/{$topic->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Learning/Topic')
                ->where('activity.rounds.0.type', 'true_false')
                ->where('activity.rounds.0.options', ['True', 'False']));
    }

    public function test_a_notebook_rejects_content_that_is_not_a_drawing(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $this->actingAs($this->unlockTermsFor($this->makeStudent()));

        $this->putJson("/learn/{$term->slug}/{$topic->slug}/note", ['drawing' => 'not-an-image'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('drawing');
    }

    public function test_ai_generates_an_extended_game_from_the_current_topic_without_questions_or_a_lesson(): void
    {
        config([
            'xplora.ai.enabled' => true,
            'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://openrouter.ai/api/v1',
            'xplora.ai.rounds' => 6,
        ]);
        Http::preventStrayRequests();
        $rounds = array_map(fn (int $number): array => [
            'type' => 'arithmetic',
            'prompt' => "Solve x + {$number} = ".($number + 5),
            'options' => [3, 4, 5, 6],
            'answer' => 5,
            'explanation' => 'Subtract the constant from both sides.',
        ], range(1, 24));
        Http::fake(['openrouter.ai/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['rounds' => $rounds])]]],
        ])]);
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeContentAdmin());

        $this->post("/admin/topics/{$topic->id}/activity/generate", [
            'title' => 'Linear equations',
            'learning_objective' => 'Solve one-step equations',
            'introduction' => 'Balance both sides.',
            'sections' => [['title' => 'Applications', 'body' => 'Use equations to budget a school trip.']],
        ])->assertRedirect()->assertSessionHas('success');

        $activity = $topic->activities()->first();
        $this->assertSame('Linear equations challenge', $activity->title);
        $this->assertSame('ai', $activity->configuration['generator']);
        $this->assertCount(10, $activity->rounds());
        $this->assertSame(0, $topic->questions()->count());
        $this->assertNull($topic->lesson()->first());
        $this->assertSame($topic->title, $topic->fresh()->title);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][1]['content'], 'Topic: Linear equations')
            && str_contains($request['messages'][1]['content'], 'Use equations to budget a school trip.')
            && $request['max_tokens'] >= 2500);

        $firstDigest = Http::recorded()->first()[0]['messages'][1]['content'];
        $this->post("/admin/topics/{$topic->id}/activity/generate", ['title' => 'Linear equations'])
            ->assertRedirect()->assertSessionHas('success');

        $secondDigest = Http::recorded()->last()[0]['messages'][1]['content'];
        $this->assertNotSame($firstDigest, $secondDigest);
        $this->assertStringContainsString('Solve x + 1 = 6', $secondDigest);
        $this->assertSame(1, $topic->activities()->count());
    }

    #[TestWith(['server_error'])]
    #[TestWith(['rate_limit'])]
    #[TestWith(['duplicate_rounds'])]
    #[TestWith(['invalid_answer'])]
    public function test_failed_ai_regeneration_reports_an_error_and_preserves_the_previous_game(string $failure): void
    {
        config([
            'xplora.ai.enabled' => true,
            'xplora.ai.max_attempts' => 1,
            'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://openrouter.ai/api/v1',
        ]);
        Http::preventStrayRequests();
        $rounds = array_map(fn (int $number): array => [
            'type' => 'true_false',
            'prompt' => $failure === 'duplicate_rounds' ? 'The Earth is round.' : "{$number} is positive.",
            'answer' => $failure === 'invalid_answer' ? 'unknown' : 'true',
        ], range(1, 24));
        Http::fake(['openrouter.ai/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['rounds' => $rounds])]]],
        ], match ($failure) {
            'server_error' => 500,
            'rate_limit' => 429,
            default => 200,
        })]);
        $topic = $this->makeTopic($this->makeTerm());
        $activity = $topic->activities()->create([
            'type' => 'mixed', 'title' => 'Existing game', 'instructions' => 'Play.',
            'configuration' => ['rounds' => [['type' => 'true_false', 'prompt' => 'Earth is round.', 'answer' => 'true', 'options' => ['True', 'False']]]],
            'points' => 1, 'order' => 0, 'status' => 'published',
        ]);
        $originalConfiguration = $activity->configuration;
        $this->actingAs($this->makeContentAdmin());

        $response = $this->post("/admin/topics/{$topic->id}/activity/generate")
            ->assertRedirect()->assertSessionHas('error')->assertSessionMissing('success');

        if ($failure === 'rate_limit') {
            $response->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'rate-limited'));
        }

        $this->assertSame($originalConfiguration, $activity->fresh()->configuration);
        Http::assertSentCount(1);
    }

    public function test_video_discovery_works_without_a_saved_lesson_and_the_result_can_be_saved_again(): void
    {
        config(['xplora.ai.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake(['www.youtube.com/*' => Http::response($this->youtubeHtml())]);
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Linear equations']);
        $this->actingAs($this->makeContentAdmin());

        $this->post("/admin/topics/{$topic->id}/video/discover", ['query' => 'Linear equations'])
            ->assertRedirect()->assertSessionHas('success');

        $video = $topic->lesson()->first()->videos()->first();
        $this->assertSame(510, $video->duration_seconds);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'Linear'));

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations', 'status' => 'published',
            'introduction' => 'My edits remain.', 'sections' => [],
            'video_title' => $video->title, 'video_url' => $video->url,
            'video_duration_seconds' => 510, 'auto_video' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('auto', $video->fresh()->source);
        $this->assertSame('My edits remain.', $topic->lesson()->first()->introduction);
        $this->assertSame(1, $topic->lesson()->first()->videos()->count());
    }

    public function test_failed_discovery_does_not_create_an_empty_lesson(): void
    {
        Http::fake(['www.youtube.com/*' => Http::response('unavailable', 503)]);
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeContentAdmin());

        $this->post("/admin/topics/{$topic->id}/video/discover")
            ->assertRedirect()->assertSessionHas('error');

        $this->assertNull($topic->lesson()->first());
    }

    public function test_invalid_generation_context_is_rejected_without_creating_a_game(): void
    {
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeContentAdmin());

        $this->postJson("/admin/topics/{$topic->id}/activity/generate", ['title' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->assertSame(0, $topic->activities()->count());
        Http::assertNothingSent();
    }

    public function test_automation_forbids_students(): void
    {
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeStudent());

        $this->post("/admin/topics/{$topic->id}/activity/generate")->assertForbidden();
        $this->post("/admin/topics/{$topic->id}/video/discover")->assertForbidden();

        $this->assertSame(0, $topic->activities()->count());
        $this->assertNull($topic->lesson()->first());
        Http::assertNothingSent();
    }

    public function test_manual_video_changes_still_enforce_the_duration_limit(): void
    {
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());
        $lesson = $this->makePublishedLesson($topic);
        $video = $lesson->videos()->create([
            'title' => 'Auto video', 'url' => 'https://www.youtube.com/watch?v=original123',
            'provider' => 'youtube', 'duration_seconds' => 510, 'source' => 'auto', 'status' => 'published',
        ]);
        $this->actingAs($this->makeContentAdmin());

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => $lesson->title, 'status' => 'published',
            'video_title' => 'Manual video', 'video_url' => 'https://www.youtube.com/watch?v=changed123',
            'video_duration_seconds' => 510, 'auto_video' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('video_duration_seconds');

        $this->assertSame('https://www.youtube.com/watch?v=original123', $video->fresh()->url);
        $this->assertSame('auto', $video->fresh()->source);
        Http::assertNothingSent();
    }
}
