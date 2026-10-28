<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicModule;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Models\Topic;
use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TopicPromptGenerationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_admin_creates_a_draft_from_topic_and_description_and_queues_the_complete_pipeline(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'title' => 'Linear equations',
            'short_description' => 'Solve one-variable equations with worked examples.',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('generation_id');

        $topic = Topic::sole();
        $this->assertSame('Linear equations', $topic->title);
        $this->assertSame(ContentStatus::Draft, $topic->status);
        $this->assertNull($topic->document);
        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'topic'
            && $job->resourceId === $topic->id && $job->context['auto_publish'] === true);
        $this->assertDatabaseCount('assessments', 0);
        Http::assertNothingSent();
    }

    public function test_description_is_required_and_students_cannot_create_topics(): void
    {
        Bus::fake();
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->postJson('/admin/topics', [
            'term_id' => $term->id, 'title' => 'Fractions',
        ])->assertUnprocessable()->assertJsonValidationErrors('short_description');
        $this->actingAs(User::factory()->create())->postJson('/admin/topics', [
            'term_id' => $term->id, 'title' => 'Fractions', 'short_description' => 'Add fractions.',
        ])->assertForbidden();
        $this->assertDatabaseCount('topics', 0);
        Bus::assertNothingDispatched();
    }

    public function test_incomplete_math_topic_cannot_be_published(): void
    {
        config(['xplora.ai.pipeline' => true]);
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft', 'title' => 'Fractions']);
        $this->actingAs(User::factory()->contentAdmin()->create())->patchJson('/admin/topics/'.$topic->id.'/status', [
            'status' => 'published',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
    }

    public function test_non_math_input_cannot_create_lessons_games_or_assessments(): void
    {
        config(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'fake-key', 'xplora.ai.nvidia.api_key' => null,
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.max_attempts' => 1]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => '{"is_math":false}']]]])]);
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft', 'title' => 'World history']);
        try {
            app(GenerateTopicModule::class)->handle($topic, fn () => null);
            $this->fail('Non-mathematics curriculum must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Only mathematics', $exception->getMessage());
        }
        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('questions', 0);
        Http::assertSentCount(1);
    }

    #[TestWith(['Solving linear equations', 'Grade 7 mathematics: solve one-variable linear equations with integer coefficients. Include worked examples and word problems.'])]
    #[TestWith(['addition', 'advance topic in addition'])]
    public function test_live_nvidia_generates_a_complete_math_topic_in_an_isolated_database(string $title, string $description): void
    {
        if (getenv('XPLORA_NVIDIA_LIVE_TEST') !== '1') {
            $this->markTestSkipped('Enable XPLORA_NVIDIA_LIVE_TEST to verify the configured NVIDIA endpoint.');
        }
        $environment = Dotenv::parse(file_get_contents(base_path('.env')));
        $limit = max(10, min(20, (int) (getenv('XPLORA_LIVE_QUESTION_COUNT') ?: 20)));
        config(['xplora.ai.enabled' => true, 'xplora.ai.pipeline' => true,
            'xplora.ai.nvidia.api_key' => $environment['NVIDIA_API_KEY'],
            'xplora.ai.nvidia.model' => $environment['XPLORA_NVIDIA_MODEL'],
            'xplora.ai.timeout' => 45, 'xplora.ai.total_timeout' => 60,
            'xplora.ai.research.enabled' => true,
            'xplora.evaluation.questions_per_topic' => $limit]);
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft', 'title' => $title,
            'short_description' => $description]);
        $module = app(GenerateTopicModule::class);
        $stage = '';
        $evaluation = $module->handle($topic, function (string $message) use (&$stage): void {
            $stage = $message;
        });
        $this->assertNotNull($evaluation, $stage.' '.($module->failureMessage() ?? 'NVIDIA could not finish the pipeline.'));
        $this->assertSame($limit, $evaluation->questions()->count());
        $this->assertNotEmpty($topic->fresh()->activities()->first()->configuration['web_sources']);
        $this->assertNotEmpty($topic->fresh()->lesson->sections);
        $this->assertCount(10, $topic->fresh()->activities()->first()->configuration['mini_games']['flashcards']);
        $this->assertCount(10, $topic->fresh()->activities()->first()->rounds());
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
    }
}
