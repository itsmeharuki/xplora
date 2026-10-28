<?php

namespace Tests\Feature;

use App\Actions\DiscoverLessonVideo;
use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicActivity;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Models\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class BackgroundGenerationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_new_topic_provider_failure_is_retryable_without_minutes_of_automatic_releases(): void
    {
        config(['xplora.ai.pipeline' => true, 'queue.default' => 'database', 'xplora.ai.enabled' => true,
            'xplora.ai.api_key' => 'test-key', 'xplora.ai.nvidia.api_key' => null,
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.max_attempts' => 1]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => Http::failedConnection()]);
        $admin = User::factory()->contentAdmin()->create();
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft']);
        $queueJob = \Mockery::mock(Job::class);
        $queueJob->shouldNotReceive('release');
        $job = new GenerateLearningContent('topic-provider-timeout', $admin->id, 'topic', $topic->id, ['auto_publish' => true]);
        $job->setJob($queueJob);

        app()->call([$job, 'handle']);

        $this->actingAs($admin)->getJson('/generation/topic-provider-timeout')->assertOk()->assertJsonPath('status', 'failed');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
        $this->assertDatabaseCount('questions', 0);
        Http::assertSentCount(1);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('xplora.ai.pipeline', false);
    }

    public function test_stale_generation_becomes_retryable_instead_of_remaining_running(): void
    {
        $admin = User::factory()->contentAdmin()->create();
        Cache::put('generation:stale-run', ['user_id' => $admin->id, 'status' => 'running', 'message' => 'Checking questions',
            'progress' => 65, 'created_at' => now()->subMinutes(20)->toIso8601String(), 'updated_at' => now()->subMinutes(12)->toIso8601String()]);

        $this->actingAs($admin)->getJson('/generation/stale-run')->assertOk()->assertJsonPath('status', 'failed')
            ->assertJsonPath('progress', 65);
        $this->assertSame('failed', Cache::get('generation:stale-run')['status']);
    }

    public function test_existing_generation_link_follows_its_recovery_and_respects_ownership(): void
    {
        $admin = User::factory()->contentAdmin()->create();
        Cache::put('generation:old-run', ['user_id' => $admin->id, 'status' => 'failed', 'replacement_id' => 'recovered-run']);
        Cache::put('generation:recovered-run', ['user_id' => $admin->id, 'status' => 'running', 'message' => 'Questions checked: 15 of 50',
            'progress' => 72, 'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String()]);
        $this->actingAs($admin)->getJson('/generation/old-run')->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('progress', 72);
        $this->actingAs(User::factory()->contentAdmin()->create())->getJson('/generation/old-run')->assertNotFound();
    }

    public function test_module_generation_retries_temporary_provider_failure_without_publishing_incomplete_content(): void
    {
        config()->set('xplora.documents.use_ai', true);
        config()->set([
            'queue.default' => 'database', 'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.max_attempts' => 1,
        ]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => Http::response([], 503)]);
        $admin = User::factory()->contentAdmin()->create();
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft', 'document' => ['status' => 'ready', 'path' => 'module.txt', 'auto_publish' => true]]);
        $queueJob = \Mockery::mock(Job::class);
        $queueJob->shouldReceive('attempts')->andReturn(1);
        $queueJob->shouldReceive('release')->once()->with(30);
        $job = new GenerateLearningContent('automatic-retry', $admin->id, 'lesson', $topic->id, ['document' => true]);
        $job->setJob($queueJob);
        app()->call([$job, 'handle']);
        $this->actingAs($admin)->getJson('/generation/automatic-retry')->assertOk()->assertJsonPath('status', 'queued');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);

        $lastAttempt = \Mockery::mock(Job::class);
        $lastAttempt->shouldReceive('attempts')->andReturn(4);
        $lastAttempt->shouldNotReceive('release');
        $job->setJob($lastAttempt);
        app()->call([$job, 'handle']);
        $this->getJson('/generation/automatic-retry')->assertOk()->assertJsonPath('status', 'failed');
    }

    public function test_generation_returns_immediately_deduplicates_requests_and_keeps_status_private(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student);
        $id = $this->postJson("/generation/topics/{$topic->id}/activity")->assertAccepted()->json('id');
        $this->postJson("/generation/topics/{$topic->id}/activity")->assertAccepted()->assertJsonPath('id', $id);
        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'queued')
            ->assertJsonPath('progress', 0)->assertJsonStructure(['created_at'])->assertJsonMissingPath('user_id');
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

        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('progress', 100)->assertJsonMissingPath('answers');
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

    public function test_lesson_reports_finished_steps_and_generates_the_quiz_before_games_and_video(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $this->freezeTime();
        $topic = $this->makeTopic($this->makeTerm());
        $topic->lesson()->create(['title' => 'Linear equations', 'status' => 'published', 'order' => 0]);
        $quiz = $topic->evaluations()->create(['title' => 'Quiz', 'status' => 'published', 'passing_score' => 60]);
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin);
        $id = app(StartContentGeneration::class)->handle($admin, 'lesson', $topic->id, ['auto_video' => true]);
        $createdAt = $this->getJson('/generation/'.$id)->json('created_at');
        $evaluation = $this->mock(GenerateTopicEvaluation::class);
        $evaluation->shouldReceive('handle')->once()->andReturnUsing(function () use ($id, $quiz) {
            $this->getJson('/generation/'.$id)->assertJsonPath('status', 'running')->assertJsonPath('progress', 0);

            return $quiz;
        });
        $activity = $this->mock(GenerateTopicActivity::class);
        $activity->shouldReceive('handle')->once()->andReturnUsing(function () use ($id) {
            $this->getJson('/generation/'.$id)->assertJsonPath('progress', 33);

            return null;
        });
        $video = $this->mock(DiscoverLessonVideo::class);
        $video->shouldReceive('handle')->once()->andReturnUsing(function () use ($id) {
            $this->getJson('/generation/'.$id)->assertJsonPath('progress', 67);

            return null;
        });

        (new GenerateLearningContent($id, $admin->id, 'lesson', $topic->id, ['auto_video' => true]))
            ->handle($activity, $evaluation, $video, app(GenerateTermAssessment::class));

        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('progress', 100)->assertJsonPath('created_at', $createdAt);
    }

    public function test_lesson_without_video_reports_quiz_completion_before_the_practice_step(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $topic = $this->makeTopic($this->makeTerm());
        $quiz = $topic->evaluations()->create(['title' => 'Quiz', 'status' => 'published', 'passing_score' => 60]);
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin);
        $id = app(StartContentGeneration::class)->handle($admin, 'lesson', $topic->id);
        $evaluation = $this->mock(GenerateTopicEvaluation::class);
        $evaluation->shouldReceive('handle')->once()->andReturn($quiz);
        $activity = $this->mock(GenerateTopicActivity::class);
        $activity->shouldReceive('handle')->once()->andReturnUsing(function () use ($id) {
            $this->getJson('/generation/'.$id)->assertJsonPath('progress', 50);

            return null;
        });
        $video = $this->mock(DiscoverLessonVideo::class);
        $video->shouldNotReceive('handle');

        (new GenerateLearningContent($id, $admin->id, 'lesson', $topic->id))
            ->handle($activity, $evaluation, $video, app(GenerateTermAssessment::class));

        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('progress', 100);
    }

    public function test_failed_lesson_quiz_skips_game_and_video_requests_and_remains_retryable(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $topic = $this->makeTopic($this->makeTerm());
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin);
        $id = app(StartContentGeneration::class)->handle($admin, 'lesson', $topic->id, ['auto_video' => true]);
        $evaluation = $this->mock(GenerateTopicEvaluation::class);
        $evaluation->shouldReceive('handle')->once()->andReturnNull();
        $evaluation->shouldReceive('failureMessage')->once()->andReturn('The AI provider took too long to respond.');
        $activity = $this->mock(GenerateTopicActivity::class);
        $activity->shouldNotReceive('handle');
        $video = $this->mock(DiscoverLessonVideo::class);
        $video->shouldNotReceive('handle');

        (new GenerateLearningContent($id, $admin->id, 'lesson', $topic->id, ['auto_video' => true, 'prepare_exam' => true]))
            ->handle($activity, $evaluation, $video, app(GenerateTermAssessment::class));

        $this->getJson('/generation/'.$id)->assertOk()->assertJsonPath('status', 'failed')
            ->assertJsonPath('progress', 0)->assertJsonPath('message', 'The AI provider took too long to respond.');
        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('evaluations', 0);
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        $retryId = app(StartContentGeneration::class)->handle($admin, 'lesson', $topic->id);
        $this->assertNotSame($id, $retryId);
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

    public function test_content_admin_cannot_generate_a_term_final_exam(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $this->makeTopic($term);

        $this->actingAs(User::factory()->contentAdmin()->create())->postJson("/generation/terms/{$term->id}/exam")->assertForbidden();

        Bus::assertNothingDispatched();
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
