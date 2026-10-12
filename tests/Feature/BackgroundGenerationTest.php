<?php

namespace Tests\Feature;

use App\Jobs\GenerateLearningContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class BackgroundGenerationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_generation_returns_immediately_deduplicates_requests_and_keeps_status_private(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student);
        $id = $this->postJson("/generation/topics/{$topic->id}/activity")->assertAccepted()->json('id');
        $this->postJson("/generation/topics/{$topic->id}/activity")->assertAccepted()->assertJsonPath('id', $id);
        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'queued')->assertJsonMissingPath('user_id');
        $this->assertDatabaseCount('activities', 0);
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        Http::assertNothingSent();
        $this->actingAs(User::factory()->create())->getJson('/generation/'.$id)->assertNotFound();
    }

    public function test_worker_publishes_content_and_reports_completion_without_exposing_answers(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $this->makeNumericQuestion($topic, '3');
        $student = $this->unlockTermsFor(User::factory()->create());

        $id = $this->actingAs($student)->postJson("/generation/topics/{$topic->id}/activity")->assertAccepted()->json('id');

        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'completed')->assertJsonMissingPath('answers');
        $this->assertNotNull($topic->publishedActivity());
    }

    public function test_worker_failure_is_retryable_and_never_creates_partial_questions(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student);

        $id = $this->postJson("/generation/topics/{$topic->id}/evaluation")->assertAccepted()->json('id');
        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'failed');
        $retryId = $this->postJson("/generation/topics/{$topic->id}/evaluation")->assertAccepted()->json('id');

        $this->assertNotSame($id, $retryId);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('evaluations', 0);
    }

    public function test_background_lesson_save_persists_content_before_dispatching_generation(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());

        $this->actingAs(User::factory()->contentAdmin()->create())->put("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Linear equations', 'status' => 'published', 'background' => true, 'auto_video' => true,
            'introduction' => 'Isolate the variable', 'sections' => [['title' => 'Example', 'body' => 'Solve x + 2 = 5.']],
        ])->assertRedirect()->assertSessionHas('generation_id');

        $this->assertDatabaseHas('lessons', ['topic_id' => $topic->id, 'introduction' => 'Isolate the variable']);
        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'lesson' && $job->resourceId === $topic->id);
        Http::assertNothingSent();
    }

    public function test_generation_requires_access_and_students_cannot_discover_videos_or_start_an_incomplete_section_exam(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->postJson("/generation/topics/{$topic->id}/activity")->assertUnauthorized();
        $student = User::factory()->create(['section' => null]);
        $this->actingAs($student)->postJson("/generation/topics/{$topic->id}/activity")->assertForbidden();
        $this->unlockTermsFor($student);
        $this->postJson("/generation/topics/{$topic->id}/video")->assertForbidden();
        $this->postJson("/generation/terms/{$term->id}/exam")->assertForbidden();
        Bus::assertNothingDispatched();
    }

    public function test_content_admin_can_prepare_a_preview_without_unlocking_student_access(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $this->makeTopic($term);

        $this->actingAs(User::factory()->contentAdmin()->create())->postJson("/generation/terms/{$term->id}/exam")->assertAccepted();

        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'exam' && $job->context['preview'] === true);
        $this->assertDatabaseCount('assessments', 0);
    }

    public function test_a_completed_section_gets_the_exam_while_an_incomplete_section_remains_locked(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $exam = $this->makeAssessment($term, [$this->makeNumericQuestion($topic, '3')]);
        $first = $this->unlockTermsFor(User::factory()->create(['section' => 'Section 1']));
        $second = $this->unlockTermsFor(User::factory()->create(['section' => 'Section 2']));
        $waiting = User::factory()->create(['section' => 'Section 2', 'grade_level' => $second->grade_level]);
        $this->completeTermFor($first, $term);
        $this->completeTermFor($second, $term);

        $this->actingAs($first)->get('/assessments/'.$exam->id)->assertOk();
        $this->postJson("/generation/terms/{$term->id}/exam")->assertAccepted();
        $this->actingAs($second)->get('/assessments/'.$exam->id)->assertForbidden();
        $this->post('/assessments/'.$exam->id, ['answers' => []])->assertForbidden();
        $this->postJson("/generation/terms/{$term->id}/exam")->assertForbidden();

        $this->assertSame(['completed' => 1, 'total' => 2, 'ready' => false], $term->sectionCompletion($waiting));
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
    }
}
