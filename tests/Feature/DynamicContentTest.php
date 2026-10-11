<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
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
        Http::fake(['www.youtube.com/*' => Http::response($this->youtubeHtml(), 200)]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['status' => 'draft']);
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
}
