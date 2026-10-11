<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Assessment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

/**
 * Cross-module sweep for the surfaces that had no coverage of their own:
 * the public pages, the contact form, the student learning pages, the
 * administration pages, assessment building and the dynamic-content
 * failure modes.
 */
class ModuleSweepTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeAdmin(string $username, Role $role): User
    {
        $user = $this->makeStudent(['username' => $username]);
        $user->update(['role' => $role]);

        return $user->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCurriculum(): array
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);

        $this->makeActivity($topic);
        $this->makeAssessment($term, [$question]);

        return compact('term', 'topic', 'evaluation', 'question');
    }

    /* ---------------------------------------------------------------
     | Module: public pages
     * -------------------------------------------------------------*/

    public function test_public_pages_render_for_guests(): void
    {
        $this->get('/')->assertOk();
        $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page->component('About'));
        $this->get('/contact')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Contact'));
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    /* ---------------------------------------------------------------
     | Module: contact form
     * -------------------------------------------------------------*/

    public function test_contact_form_accepts_a_valid_message(): void
    {
        $this->post('/contact', [
            'name' => 'Ana Dela Cruz',
            'subject' => 'Question about Grade 10',
            'email' => 'ana@example.test',
            'message' => 'Which section covers linear equations?',
        ])->assertRedirect(route('contact'));

        $this->assertEquals(
            'Thanks! Your message has been sent — we usually reply within one working day.',
            session('success'),
        );
    }

    public function test_contact_form_validates_every_field(): void
    {
        $this->post('/contact', [
            'name' => '',
            'subject' => '',
            'email' => 'not-an-email',
            'message' => '',
        ])->assertSessionHasErrors(['name', 'subject', 'email', 'message']);
    }

    /* ---------------------------------------------------------------
     | Module: student learning surface
     * -------------------------------------------------------------*/

    public function test_every_student_page_renders_for_an_enrolled_student(): void
    {
        $this->buildCurriculum();
        $this->actingAs($this->makeStudent());

        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Student/Dashboard'));
        $this->get('/progress')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Student/Progress'));
        $this->get('/profile')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Student/Profile'));
    }

    public function test_every_learning_page_renders_for_an_enrolled_student(): void
    {
        $term = $this->buildCurriculum();
        $student = $this->unlockTermsFor($this->makeStudent());
        $this->completeTermFor($student, $term['term']);
        $this->actingAs($student);

        $this->get('/learn')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Learning/Terms'));

        $this->get("/learn/{$term['term']->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Learning/Topics'));

        $this->get("/learn/{$term['term']->slug}/{$term['topic']->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Learning/Topic'));

        $this->get("/learn/{$term['term']->slug}/{$term['topic']->slug}/evaluation")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Learning/Evaluation'));

        $this->get('/assessments/'.Assessment::first()->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Assessment/Take'));
    }

    /* ---------------------------------------------------------------
     | Module: administration surface
     * -------------------------------------------------------------*/

    public function test_every_administration_page_renders_for_a_system_administrator(): void
    {
        $term = $this->buildCurriculum();
        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $pages = [
            ['/admin', 'Admin/Dashboard'],
            ['/admin/terms', 'Admin/Terms'],
            ['/admin/topics', 'Admin/Topics'],
            ["/admin/topics/{$term['topic']->id}/edit", 'Admin/TopicEditor'],
            ['/admin/assessments', 'Admin/Assessments'],
            ['/admin/students', 'Admin/Students'],
            ['/admin/users', 'Admin/Users'],
        ];

        foreach ($pages as [$path, $component]) {
            $this->get($path)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_students_cannot_reach_any_administration_page(): void
    {
        $term = $this->buildCurriculum();
        $this->actingAs($this->makeStudent());

        foreach ([
            '/admin',
            '/admin/terms',
            '/admin/topics',
            '/admin/assessments',
            '/admin/students',
            '/admin/users',
            '/teacher',
        ] as $path) {
            $this->get($path)->assertForbidden();
        }

        $this->get("/admin/topics/{$term['topic']->id}/edit")->assertForbidden();
    }

    /* ---------------------------------------------------------------
     | Module: assessment building
     * -------------------------------------------------------------*/

    public function test_building_an_automatic_final_exam_without_a_manual_form_succeeds(): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test',
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 1]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['questions' => [
            ['type' => 'numeric', 'prompt' => 'Solve 2x + 3 = 17.', 'answer' => '7', 'explanation' => 'Subtract 3 then divide by 2.'],
            ['type' => 'numeric', 'prompt' => 'Solve 3x - 2 = 19.', 'answer' => '7', 'explanation' => 'Add 2 then divide by 3.'],
        ]])]]]])]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makeNumericQuestion($topic, '7');

        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $this->post("/admin/terms/{$term->id}/assessments")->assertSessionHas('success');

        $assessment = Assessment::sole();
        $this->assertSame($term->name.' final exam', $assessment->title);
        $this->assertSame(2, $assessment->questions()->count());
        $this->assertSame(ContentStatus::Published, $assessment->status);
        Http::assertSentCount(1);
    }

    public function test_building_an_assessment_with_no_published_questions_leaves_no_orphan(): void
    {
        // A published term with no questions at all: the build must throw,
        // and nothing may be persisted.
        $term = $this->makeTerm();

        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $this->post("/admin/terms/{$term->id}/assessments", [
            'title' => 'Empty exam',
            'passing_score' => 60,
        ])->assertSessionHasErrors('questions');

        $this->assertSame(0, Assessment::count());
    }

    /* ---------------------------------------------------------------
     | Module: dynamic content (failure modes)
     * -------------------------------------------------------------*/

    public function test_a_failed_youtube_lookup_still_saves_the_lesson(): void
    {
        Http::fake(['www.youtube.com/*' => Http::response('gateway down', 503)]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Start with 6 + 7 = 13.']],
            'auto_video' => true,
        ])->assertRedirect();

        $lesson = Lesson::where('topic_id', $topic->id)->first();

        $this->assertNotNull($lesson, 'The lesson must survive a discovery failure');
        $this->assertSame(0, $lesson->videos()->count());
    }

    public function test_an_ai_error_falls_back_to_the_rule_based_generator(): void
    {
        config()->set('xplora.ai.enabled', true);
        config()->set('xplora.ai.api_key', 'sk-test-key');
        config()->set('xplora.ai.model', 'some/model');

        Http::fake([
            'openrouter.ai/*' => Http::response('server error', 500),
            'www.youtube.com/*' => Http::response('down', 503),
        ]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makeNumericQuestion($topic, '7');
        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Start with 6 + 7 = 13.']],
            'auto_video' => true,
        ])->assertRedirect();

        $activity = Activity::where('topic_id', $topic->id)->first();

        $this->assertNotNull($activity, 'A game must still be produced when the AI is down');
        $this->assertSame('rule_based', $activity->configuration['generator'] ?? null);
        $this->assertNotEmpty($activity->configuration['rounds'] ?? []);
    }

    public function test_a_non_json_ai_response_falls_back_to_the_rule_based_generator(): void
    {
        config()->set('xplora.ai.enabled', true);
        config()->set('xplora.ai.api_key', 'sk-test-key');
        config()->set('xplora.ai.model', 'some/model');

        Http::fake([
            'openrouter.ai/*' => Http::response('I am prose, not JSON.', 200),
            'www.youtube.com/*' => Http::response('down', 503),
        ]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makeNumericQuestion($topic, '7');
        $this->actingAs($this->makeAdmin('root', Role::SystemAdmin));

        $this->putJson("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations',
            'status' => ContentStatus::Published->value,
            'sections' => [['title' => 'Warm up', 'body' => 'Start with 6 + 7 = 13.']],
            'auto_video' => true,
        ])->assertRedirect();

        $activity = Activity::where('topic_id', $topic->id)->first();

        $this->assertNotNull($activity);
        $this->assertSame('rule_based', $activity->configuration['generator'] ?? null);
    }
}
