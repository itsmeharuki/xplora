<?php

namespace Tests\Feature;

use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentCategorizer;
use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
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

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('xplora.ai.pipeline', false);
        config()->set('xplora.documents.use_ai', true);
    }

    public function test_pdf_module_is_read_and_published_with_its_lesson_assessment_and_game_automatically(): void
    {
        Storage::fake('local');
        $this->fakeDocumentGeneration();
        $text = 'Addition example: 3 + 4 = 7. Add four by counting four steps forward.';
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Arithmetic.pdf', $this->pdfDocument($text)),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $topic = Topic::sole();
        $this->assertSame('pdf', $topic->document['extension']);
        $this->assertSame('ready', $topic->document['status']);
        $this->assertSame(ContentStatus::Published, $topic->status);
        $this->assertStringContainsString($text, $topic->publishedLesson()->sections->pluck('body')->implode(''));
        $this->assertSame(2, $topic->publishedEvaluation()->questions()->count());
        $this->assertCount(10, $topic->publishedActivity()->rounds());
        $this->assertFalse($topic->document['auto_publish']);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$topic->term->slug.'/'.$topic->slug)->assertOk();
    }

    public function test_module_categories_publish_together_only_after_every_assessment_and_game_is_ready(): void
    {
        Storage::fake('local');
        Bus::fake([GenerateLearningContent::class]);
        $this->fakeDocumentGeneration();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id,
            'document' => UploadedFile::fake()->createWithContent('Arithmetic.txt', "# Addition\nAdd four to a number.\n# Subtraction\nSubtract two from a number."),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $jobs = Bus::dispatched(GenerateLearningContent::class)->values();
        $this->assertCount(2, $jobs);
        app()->call([$jobs[0], 'handle']);
        $this->assertSame(0, Topic::published()->count());
        app()->call([$jobs[1], 'handle']);
        $this->assertSame(2, Topic::published()->count());
        foreach (Topic::all() as $topic) {
            $this->assertNotNull($topic->publishedLesson());
            $this->assertNotNull($topic->publishedEvaluation());
            $this->assertNotNull($topic->publishedActivity());
        }
        $first = Topic::orderBy('order')->first();
        $this->patch('/admin/topics/'.$first->id.'/status', ['status' => 'draft'])->assertSessionHasNoErrors();
        app()->call([$jobs[0], 'handle']);
        $this->assertSame(ContentStatus::Draft, $first->fresh()->status);
    }

    public function test_large_pipeline_upload_splits_into_term_topics_and_generates_categories_sequentially(): void
    {
        Storage::fake('local');
        Bus::fake();
        config()->set('xplora.ai.pipeline', true);
        $admin = User::factory()->contentAdmin()->create();
        $term = $this->makeTerm();
        $source = str_repeat('A polynomial combines mathematical terms with integer powers. ', 3600);

        $this->actingAs($admin)->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Algebra.txt', $source),
        ])->assertRedirect();

        $root = Topic::sole();
        $job = Bus::dispatched(ImportTopicDocument::class)->first();
        app()->call([$job, 'handle']);
        $categories = Topic::where('term_id', $term->id)->orderBy('order')->get();

        $this->assertCount(3, $categories);
        $this->assertSame(3, $root->fresh()->document['category_count']);
        $this->assertSame(3, $categories->pluck('document.category_index')->unique()->count());
        $this->assertTrue($categories->every(fn (Topic $category): bool => $category->document['status'] === 'ready'
            && mb_strlen(implode('', array_column($category->document['source_input']['lesson']['sections'], 'body'))) <= 100000));
        Bus::assertNotDispatched(GenerateLearningContent::class);

        $syncUrl = '/admin/topics/'.$root->id.'/document/sync';
        $this->postJson($syncUrl)->assertOk()->assertJsonPath('status', 'running');
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        $first = Bus::dispatched(GenerateLearningContent::class)->first();
        $firstCategory = $categories->firstWhere('id', $first->resourceId);
        Cache::put('generation:'.$first->generationId, ['status' => 'completed', 'progress' => 100], now()->addHour());
        $firstCategory->update(['document' => [...$firstCategory->document, 'pipeline_version' => 'v1']]);

        $this->postJson($syncUrl)->assertOk()->assertJsonPath('status', 'running');
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 2);
        $this->assertTrue($categories->every(fn (Topic $category): bool => $category->term_id === $term->id
            && $category->document['source_topic_id'] === $root->id));
    }

    public function test_pdf_without_readable_text_stays_unpublished_and_reports_the_problem(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Empty.pdf', $this->pdfDocument('')),
        ])->assertRedirect();
        $topic = Topic::sole();
        $this->assertSame('failed', $topic->document['status']);
        $this->assertSame(ContentStatus::Draft, $topic->status);
        $this->assertStringContainsString('No readable lesson text', $topic->document['error']);
    }

    private function fakeDocumentGeneration(): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 2]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => function ($request) {
            $game = str_contains($request['messages'][0]['content'], 'practice game');
            $items = array_map(fn (int $index): array => $game ? [
                'type' => 'arithmetic', 'prompt' => $index.' + 4', 'answer' => $index + 4,
                'options' => [$index + 3, $index + 4, $index + 5, $index + 6], 'explanation' => 'Add four.',
            ] : ['type' => 'numeric', 'prompt' => 'Add four to '.$index, 'answer' => (string) ($index + 4), 'explanation' => 'Count four steps forward.'], range(1, $game ? 24 : 2));

            return Http::response(['choices' => [['message' => ['content' => json_encode([$game ? 'rounds' : 'questions' => $items])]]]]);
        }]);
    }

    private function pdfDocument(string $text): string
    {
        $stream = 'BT /F1 12 Tf 72 720 Td ('.$text.') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF";
    }

    public function test_document_headings_become_separate_category_lessons_without_losing_source_text(): void
    {
        Storage::fake('local');
        Bus::fake([GenerateLearningContent::class]);
        $text = "# Addition\nThree plus four equals seven.\n\n# Subtraction\nEight minus two equals six.";
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Arithmetic.txt', $text),
        ])->assertRedirect();

        $topics = Topic::orderBy('order')->get();
        $this->assertSame(['Addition', 'Subtraction'], $topics->pluck('title')->all());
        $this->assertSame($text, $topics->map(fn (Topic $topic): string => $topic->lesson->sections->pluck('body')->implode(''))->implode(''));
        $this->assertSame($topics[0]->id, $topics[1]->document['source_topic_id']);
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 2);
        $this->get('/admin/topics/'.$topics[0]->id.'/edit')->assertInertia(fn (Assert $page) => $page->has('document_categories', 2));
        $this->patch('/admin/topics/'.$topics[1]->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
    }

    public function test_ai_categories_must_cover_all_paragraphs_and_keep_the_original_text(): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1']);
        Http::preventStrayRequests();
        $text = "Addition examples.\n\nMore addition examples.\n\nSubtraction examples.";
        Http::fake(['ai.example.test/*' => Http::sequence()->push(['choices' => [['message' => ['content' => json_encode(['categories' => [
            ['title' => 'Addition', 'start' => 0, 'end' => 1], ['title' => 'Subtraction', 'start' => 2, 'end' => 2],
        ]])]]]])->push(['choices' => [['message' => ['content' => json_encode(['categories' => [
            ['title' => 'Missing content', 'start' => 0, 'end' => 0],
        ]])]]]])]);
        $categories = app(DocumentCategorizer::class)->categorize($text, 'Arithmetic');
        $this->assertSame(['Addition', 'Subtraction'], array_column($categories, 'title'));
        $this->assertSame($text, implode('', array_column($categories, 'body')));
        Http::assertSentCount(1);

        $this->assertSame([['title' => 'Arithmetic', 'body' => $text]], app(DocumentCategorizer::class)->categorize($text, 'Arithmetic'));
    }

    public function test_large_text_documents_are_read_in_bounded_categories_instead_of_rejected(): void
    {
        Storage::fake('local');
        $text = str_repeat("A lesson about addition: 3 + 4 = 7.\n", 4000);
        Storage::disk('local')->put('large.txt', $text);
        $chunks = iterator_to_array(app(DocumentTextExtractor::class)->chunks(Storage::disk('local')->path('large.txt'), 'txt'));
        $this->assertGreaterThan(1, count($chunks));
        $this->assertSame(rtrim($text), implode('', $chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(20000, mb_strlen($chunk));
        }
    }

    public function test_document_replacement_archives_old_categories_and_resets_student_completion(): void
    {
        Bus::fake([ImportTopicDocument::class]);
        Storage::fake('local');
        $root = $this->makeTopic($this->makeTerm(), ['document' => ['path' => 'old.txt', 'status' => 'ready']]);
        $child = $this->makeTopic($root->term, ['document' => ['path' => 'old.txt', 'status' => 'ready', 'source_topic_id' => $root->id]]);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $root->term);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics/'.$root->id.'/document', [
            'document' => UploadedFile::fake()->createWithContent('New.txt', 'New lesson content: addition and subtraction.'),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(ContentStatus::Archived, $child->fresh()->status);
        $this->assertNull($root->progress()->where('user_id', $student->id)->sole()->completed_at);
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    public function test_document_assessment_is_capped_at_twenty_and_published_together(): void
    {
        Storage::fake('local');
        config()->set([
            'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1',
            'xplora.evaluation.questions_per_topic' => 50,
        ]);
        Http::preventStrayRequests();
        $batch = 0;
        Http::fake(['ai.example.test/*' => function ($request) use (&$batch) {
            $game = str_contains($request['messages'][0]['content'], 'practice game');
            preg_match('/exactly (\d+)/', $request['messages'][0]['content'], $match);
            $count = (int) $match[1];
            $batch++;
            $questions = array_map(fn (int $index): array => $game ? [
                'type' => 'arithmetic', 'prompt' => ($index + $batch * 100).' + 4', 'answer' => $index + $batch * 100 + 4,
                'options' => [$index + $batch * 100 + 3, $index + $batch * 100 + 4, $index + $batch * 100 + 5, $index + $batch * 100 + 6],
                'explanation' => 'Add four.',
            ] : ['type' => 'numeric', 'prompt' => 'Add 4 to '.($index + $batch * 100), 'answer' => (string) ($index + $batch * 100 + 4), 'explanation' => 'Use the addition method taught.'], range(1, $count));

            return Http::response(['choices' => [['message' => ['content' => json_encode([$game ? 'rounds' : 'questions' => $questions])]]]]);
        }]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Addition.txt', 'Add four to a number by counting four steps forward.'),
        ])->assertRedirect();
        $topic = Topic::sole();
        $this->assertSame(20, $topic->evaluations()->sole()->questions()->count());
        $this->assertSame(20, $topic->evaluations()->sole()->questions()->pluck('prompt')->unique()->count());
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertNotNull($topic->fresh()->publishedEvaluation());
        $this->assertNotNull($topic->fresh()->publishedActivity());
        Http::assertSentCount(2);
    }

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
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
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
        $this->assertSame("Linear equations\n\nSubtract 2 from both sides.", implode('', iterator_to_array(app(DocumentTextExtractor::class)->chunks($path, 'docs'))));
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
        $this->assertCount(10, $topic->activities()->sole()->rounds());
        $this->assertSame(ContentStatus::Published, $topic->activities()->sole()->status);
        $this->assertSame(ContentStatus::Published, $topic->status);
        $this->assertSame(ContentStatus::Published, $topic->lesson->status);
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
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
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
            ->assertSessionHasErrors(['title', 'short_description']);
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
