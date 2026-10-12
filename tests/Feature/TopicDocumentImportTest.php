<?php

namespace Tests\Feature;

use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;
use ZipArchive;

class TopicDocumentImportTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_upload_creates_a_private_draft_and_returns_before_document_or_ai_processing(): void
    {
        Bus::fake([ImportTopicDocument::class, GenerateLearningContent::class]);
        Storage::fake('local');
        Http::fake();
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin)->post('/admin/topics', [
            'term_id' => $term->id,
            'document' => UploadedFile::fake()->createWithContent('Linear equations.txt', 'Solve x + 2 = 5 by subtracting 2 from both sides.'),
        ])->assertRedirect()->assertSessionHas('success');

        $topic = Topic::sole();
        $this->assertSame('Linear equations', $topic->title);
        $this->assertSame(ContentStatus::Draft, $topic->status);
        $this->assertSame('queued', $topic->document['status']);
        Storage::disk('local')->assertExists($topic->document['path']);
        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('assessments', 0);
        Bus::assertDispatched(ImportTopicDocument::class, fn ($job): bool => $job->topicId === $topic->id && $job->userId === $admin->id);
        Bus::assertNotDispatched(GenerateLearningContent::class);
        Http::assertNothingSent();
        $this->get('/admin/topics/'.$topic->id.'/edit')->assertInertia(fn (Assert $page) => $page
            ->where('document.status', 'queued')->missing('document.path'));
    }

    public function test_text_document_becomes_the_full_lesson_and_queues_games_and_quiz_without_an_exam(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Storage::fake('local');
        Http::fake();
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $text = 'Lesson source: Solve x + 2 = 5. '.str_repeat('Subtract 2 from both sides. ', 200);
        $this->actingAs($admin)->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Equations.txt', $text),
        ])->assertRedirect();

        $topic = Topic::sole();
        $this->assertSame('ready', $topic->document['status']);
        $this->assertSame(trim($text), $topic->lesson->sections->pluck('body')->implode(''));
        $this->assertSame(ContentStatus::Draft, $topic->lesson->status);
        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'lesson'
            && $job->context['document'] === true && ! isset($job->context['prepare_exam']));
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        Http::assertNothingSent();
        $this->assertDatabaseCount('assessments', 0);
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertRedirect();
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$term->slug.'/'.$topic->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('lesson.sections', 2)->where('lesson.sections.0.body', mb_substr(trim($text), 0, 5000)));
        Http::assertNothingSent();
    }

    public function test_word_document_preserves_paragraphs_and_table_text(): void
    {
        Storage::fake('local');
        $path = Storage::disk('local')->path('lesson.docx');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::CREATE);
        $archive->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Linear equations</w:t></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Subtract 2 from both sides.</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>');
        $archive->close();

        $this->assertSame("Linear equations\n\nSubtract 2 from both sides.", app(DocumentTextExtractor::class)->extract($path, 'docx'));
    }

    public function test_uploaded_lesson_generates_document_based_games_and_quiz_then_publishes_for_students(): void
    {
        Storage::fake('local');
        config()->set([
            'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 2,
        ]);
        $quiz = [
            ['type' => 'numeric', 'prompt' => 'How much is 3 + 4?', 'answer' => '7', 'explanation' => 'Add three and four.'],
            ['type' => 'numeric', 'prompt' => 'How much is 8 - 2?', 'answer' => '6', 'explanation' => 'Subtract two from eight.'],
        ];
        $rounds = array_map(fn (int $number): array => [
            'type' => 'arithmetic', 'prompt' => $number.' + 4', 'answer' => $number + 4,
            'options' => [$number + 3, $number + 4, $number + 5, $number + 6], 'explanation' => 'Add four.',
        ], range(1, 24));
        Http::fake(['ai.example.test/*' => fn ($request) => Http::response(['choices' => [['message' => ['content' => json_encode(
            str_contains($request['messages'][0]['content'], 'practice game') ? ['rounds' => $rounds] : ['questions' => $quiz]
        )]]]])]);
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin)->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Addition.txt', 'Document example: 3 + 4 = 7. Subtraction example: 8 - 2 = 6.'),
        ])->assertRedirect();

        $topic = Topic::sole();
        $this->assertSame('ready', $topic->document['status']);
        $this->assertSame(2, $topic->evaluations()->sole()->questions()->count());
        $this->assertCount(24, $topic->activities()->sole()->rounds());
        $this->assertSame(ContentStatus::Draft, $topic->activities()->sole()->status);
        $this->getJson('/generation/'.$topic->document['generation_id'])->assertJsonPath('status', 'completed');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][1]['content'], 'Document example: 3 + 4 = 7.'));
        $this->assertDatabaseCount('assessments', 0);
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertRedirect();
        $this->assertNotNull($topic->publishedEvaluation());
        $this->assertNotNull($topic->publishedActivity());
        Http::assertSentCount(2);
    }

    public function test_ai_failure_keeps_the_document_lesson_and_can_still_prepare_source_based_practice(): void
    {
        Storage::fake('local');
        Http::fake();
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Addition.txt', 'Worked example: 3 + 4 = 7. Add the two numbers to find their sum.'),
        ])->assertRedirect();

        $topic = Topic::sole();
        $this->assertSame('ready', $topic->document['status']);
        $this->assertNotNull($topic->lesson);
        $this->assertNotNull($topic->activities()->first());
        $this->getJson('/generation/'.$topic->document['generation_id'])->assertJsonPath('status', 'failed')
            ->assertJsonPath('message', 'Your document lesson is ready, but its quiz or practice games could not finish. Use the generation buttons to retry.');
        $this->get('/admin/topics/'.$topic->id.'/edit')->assertOk();
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertRedirect();
        $this->assertNull($topic->fresh()->publishedEvaluation());
        Http::assertNothingSent();
    }

    public function test_unreadable_document_reports_failure_and_cannot_be_published(): void
    {
        Storage::fake('local');
        Http::fake();
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Empty.txt', 'Too short'),
        ])->assertRedirect();
        $topic = Topic::sole();
        $this->assertSame('failed', $topic->document['status']);
        $this->assertStringContainsString('No readable lesson text', $topic->document['error']);
        $this->assertDatabaseCount('lessons', 0);
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_upload_requires_a_supported_document_and_content_management_access(): void
    {
        Bus::fake([ImportTopicDocument::class]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Lesson.txt', 'Some readable lesson content.'),
        ])->assertForbidden();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', ['term_id' => $term->id])
            ->assertSessionHasErrors('document');
        $this->post('/admin/topics', ['term_id' => $term->id, 'document' => UploadedFile::fake()->create('Lesson.exe', 1, 'application/octet-stream')])
            ->assertSessionHasErrors('document');
        $this->assertDatabaseCount('topics', 0);
        Bus::assertNotDispatched(ImportTopicDocument::class);
    }

    public function test_replacement_is_blocked_while_processing_and_a_failed_import_can_be_replaced(): void
    {
        Bus::fake([ImportTopicDocument::class]);
        Storage::fake('local');
        $admin = User::factory()->contentAdmin()->create();
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['path' => 'old.txt', 'status' => 'processing']]);
        $this->actingAs($admin)->post('/admin/topics/'.$topic->id.'/document', [
            'document' => UploadedFile::fake()->createWithContent('New.txt', 'Replace with new readable lesson text.'),
        ])->assertSessionHasErrors('document');
        $this->assertSame('old.txt', $topic->fresh()->document['path']);
        $topic->update(['document' => ['path' => 'old.txt', 'status' => 'failed']]);
        $this->post('/admin/topics/'.$topic->id.'/document', [
            'document' => UploadedFile::fake()->createWithContent('New.txt', 'Replace with new readable lesson text.'),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('queued', $topic->fresh()->document['status']);
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    public function test_old_document_jobs_do_not_overwrite_a_new_upload(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['path' => 'new.txt', 'status' => 'queued']]);
        $admin = User::factory()->contentAdmin()->create();
        (new ImportTopicDocument($topic->id, $admin->id, 'old.txt'))->handle(app(DocumentTextExtractor::class), app(StartContentGeneration::class));

        $this->assertSame('queued', $topic->fresh()->document['status']);
        $this->assertDatabaseCount('lessons', 0);
        Bus::assertNotDispatched(GenerateLearningContent::class);
    }
}
