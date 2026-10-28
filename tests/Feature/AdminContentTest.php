<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicModule;
use App\Enums\ContentStatus;
use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AdminContentTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeContentAdmin()
    {
        $admin = $this->makeStudent(['username' => 'editor']);
        $admin->update(['role' => Role::ContentAdmin]);

        return $admin;
    }

    public function test_topics_index_exposes_the_filters_prop(): void
    {
        $this->makeTerm();
        $this->actingAs($this->makeContentAdmin());

        $this->get('/admin/topics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Topics')
                ->has('topics')
                ->has('terms')
                ->has('pagination')
                ->has('filters'));
    }

    public function test_topic_editor_renders_with_lesson_and_questions(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $this->makePublishedLesson($topic);
        $question = $this->makeNumericQuestion($topic, '4');
        $evaluation = $this->makeEvaluation($topic);
        $this->attachQuestion($evaluation, $question);

        $this->actingAs($this->makeContentAdmin());

        $this->get("/admin/topics/{$topic->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/TopicEditor')
                ->where('topic.id', $topic->id)
                ->has('lesson.sections', 1)
                ->has('questions', 1)
                ->has('evaluation'));
    }

    public function test_lesson_video_must_respect_the_configured_duration_limit(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeContentAdmin());

        $payload = [
            'title' => 'Lesson',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Concept', 'body' => 'Body']],
            'video_url' => 'https://www.youtube.com/watch?v=abc',
            'video_duration_seconds' => (int) config('xplora.video.max_duration_seconds') + 100,
        ];

        $this->putJson("/admin/topics/{$topic->id}/lesson", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('video_duration_seconds');

        $payload['video_duration_seconds'] = 95;
        $this->putJson("/admin/topics/{$topic->id}/lesson", $payload)->assertRedirect();

        $this->assertSame(1, $topic->lesson()->first()->videos()->count());
    }

    public function test_multiple_choice_question_requires_a_correct_choice(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs($this->makeContentAdmin());

        $this->postJson("/admin/topics/{$topic->id}/questions", [
            'type' => 'multiple_choice',
            'prompt' => 'Pick one',
            'points' => 1,
            'status' => ContentStatus::Published->value,
            'choices' => [
                ['label' => 'A', 'value' => 'a', 'is_correct' => false],
                ['label' => 'B', 'value' => 'b', 'is_correct' => false],
            ],
        ])->assertUnprocessable();

        $this->assertSame(0, $topic->questions()->count());
    }

    public function test_publishing_a_topic_makes_it_visible_to_students(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['status' => 'draft', 'title' => 'Algebra', 'short_description' => 'basics of algebra']);
        $this->assertNotNull(app(GenerateTopicModule::class)->handle($topic, fn () => null));
        $admin = $this->makeContentAdmin();

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));
        $this->get("/learn/{$term->slug}/{$topic->slug}")->assertForbidden();

        $this->actingAs($admin);
        $this->patch("/admin/topics/{$topic->id}/status", ['status' => 'published'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(ContentStatus::Published, $topic->fresh()->status);

        $this->actingAs($this->unlockTermsFor($student));
        $this->get("/learn/{$term->slug}/{$topic->slug}")->assertOk();
    }

    public function test_administration_records_audit_entries(): void
    {
        $term = $this->makeTerm();
        $admin = $this->makeContentAdmin();
        $topic = $this->makeTopic($term, ['title' => 'Algebra', 'slug' => 'audited-topic', 'short_description' => 'basics of algebra', 'status' => 'draft']);
        $this->assertNotNull(app(GenerateTopicModule::class)->handle($topic, fn () => null));

        $this->actingAs($admin);
        $this->patch("/admin/topics/{$topic->id}/status", ['status' => 'published'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'topic.published',
        ]);
    }
}
