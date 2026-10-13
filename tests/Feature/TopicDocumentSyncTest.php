<?php

namespace Tests\Feature;

use App\Jobs\GenerateLearningContent;
use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TopicDocumentSyncTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('xplora.ai.pipeline', false);
        config()->set('xplora.documents.use_ai', true);
    }

    public function test_module_sync_reads_the_upload_and_finishes_in_saved_batches_without_a_worker(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 7]);
        Http::preventStrayRequests();
        $batch = 0;
        Http::fake(['ai.example.test/*' => function ($request) use (&$batch) {
            $batch++;
            preg_match('/exactly (\d+)/', $request['messages'][0]['content'], $match);
            $questions = array_map(fn (int $number): array => ['type' => 'numeric', 'prompt' => 'Add four to '.($number + $batch * 10),
                'answer' => (string) ($number + $batch * 10 + 4), 'explanation' => 'Count four steps forward.'], range(1, (int) $match[1]));

            return Http::response(['choices' => [['message' => ['content' => json_encode(['questions' => $questions])]]]]);
        }]);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Addition.txt', 'Add four to a number by counting four steps forward.'),
        ])->assertRedirect();
        $topic = Topic::sole();
        $url = '/admin/topics/'.$topic->id.'/document/sync';
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'queued')->assertJsonMissingPath('document.path');
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('progress', 20);
        $this->postJson($url)->assertOk()->assertJsonPath('categories.0.questions', 5)->assertJsonPath('categories.0.quiz_ready', false);
        $this->assertSame(0, $topic->evaluations()->count());
        $this->postJson($url)->assertOk()->assertJsonPath('categories.0.questions', 7)->assertJsonPath('categories.0.quiz_ready', true);
        $this->postJson($url)->assertOk()->assertJsonPath('categories.0.game_ready', true);
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('progress', 100);
        $this->assertTrue($topic->fresh()->isPublished());
        $this->assertNotNull($topic->publishedLesson());
        $this->assertNotNull($topic->publishedEvaluation());
        $this->assertNotNull($topic->publishedActivity());
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'completed');
        $this->assertDatabaseCount('questions', 7);
        Http::assertSentCount(2);
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    public function test_sync_requires_content_management_access_and_excludes_manual_topics(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $url = '/admin/topics/'.$topic->id.'/document/sync';
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->actingAs(User::factory()->contentAdmin()->create())->postJson($url)->assertNotFound();
    }

    public function test_sync_reports_document_extraction_as_running_instead_of_queued(): void
    {
        config()->set('xplora.ai.pipeline', true);
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['path' => 'module.txt', 'status' => 'processing']]);

        $this->actingAs(User::factory()->contentAdmin()->create())
            ->getJson('/admin/topics/'.$topic->id.'/document/sync')
            ->assertOk()
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('progress', 10)
            ->assertJsonPath('message', 'Reading the uploaded module and splitting it into topic categories…');
    }

    public function test_sync_restarts_a_stale_deferred_generation_without_a_worker(): void
    {
        config()->set('xplora.ai.pipeline', true);
        config()->set('queue.default', 'deferred');
        Bus::fake([GenerateLearningContent::class]);
        $topic = $this->makeTopic($this->makeTerm(), ['document' => [
            'path' => 'module.txt', 'status' => 'ready', 'source_topic_id' => null,
            'generation_id' => 'stale-generation', 'source_input' => ['title' => 'Topic', 'lesson' => ['sections' => [['title' => 'Part', 'body' => 'A topic has readable source text.']]]],
        ]]);
        Cache::put('generation:stale-generation', ['user_id' => 1, 'status' => 'queued', 'message' => 'Retrying automatically…',
            'progress' => 10, 'created_at' => now()->subMinutes(5)->toIso8601String()], now()->addHour());
        $admin = User::factory()->contentAdmin()->create();

        $this->actingAs($admin)->postJson('/admin/topics/'.$topic->id.'/document/sync')
            ->assertOk()->assertJsonPath('status', 'running');

        $this->assertNotSame('stale-generation', $topic->fresh()->document['generation_id']);
        $this->assertSame('failed', Cache::get('generation:stale-generation')['status']);
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
    }

    public function test_failed_question_batches_keep_prepared_questions_and_return_a_useful_error(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.max_attempts' => 1, 'xplora.evaluation.questions_per_topic' => 7]);
        Http::preventStrayRequests();
        $questions = array_map(fn (int $number): array => ['type' => 'numeric', 'prompt' => 'Add four to '.$number, 'answer' => (string) ($number + 4), 'explanation' => 'Count forward.'], range(1, 5));
        Http::fake(['ai.example.test/*' => Http::sequence()->push(['choices' => [['message' => ['content' => json_encode(['questions' => $questions])]]]])->push([], 503)]);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Addition.txt', 'Add four by counting four steps forward.'),
        ])->assertRedirect();
        $topic = Topic::sole();
        $url = '/admin/topics/'.$topic->id.'/document/sync';
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk()->assertJsonPath('categories.0.questions', 5);
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->getJson($url)->assertOk()->assertJsonPath('categories.0.questions', 5);
        $this->assertFalse($topic->fresh()->isPublished());
    }

    public function test_concurrent_sync_requests_do_not_process_the_same_module_twice(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['path' => 'module.txt', 'status' => 'queued']]);
        $lock = Cache::lock('module-sync:'.$topic->id, 650);
        $lock->get();
        $this->actingAs(User::factory()->contentAdmin()->create())->postJson('/admin/topics/'.$topic->id.'/document/sync')->assertConflict();
        $lock->release();
    }
}
