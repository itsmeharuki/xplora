<?php

namespace Tests\Feature;

use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentTextCleaner;
use App\Services\Documents\DocumentTextExtractor;
use App\Services\Documents\SourceQuestionGenerator;
use App\Services\Games\RuleBasedGameGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;
use ZipArchive;

class ModuleContentQualityTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('xplora.ai.pipeline', false);
    }

    /** @return array<string, array{string}> */
    public static function recoverableModules(): array
    {
        $source = "\u{FEFF}A coeﬃcient is a numerical factor in an algebraic term.\n\nA poly-\nnomial combines mathematical terms with integer powers.\n\nWorked example:\u{00A0}3 + 4 = 7.";

        return [
            'UTF-8 typography' => [$source],
            'UTF-16 little endian' => [mb_convert_encoding($source, 'UTF-16LE', 'UTF-8')],
            'UTF-16 big endian' => [mb_convert_encoding($source, 'UTF-16BE', 'UTF-8')],
            'UTF-32 little endian' => [mb_convert_encoding($source, 'UTF-32LE', 'UTF-8')],
            'UTF-32 big endian' => [mb_convert_encoding($source, 'UTF-32BE', 'UTF-8')],
        ];
    }

    #[DataProvider('recoverableModules')]
    public function test_module_cleanup_produces_readable_quizzes_and_distinct_two_step_exams_without_ai(string $source): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        Http::preventStrayRequests();
        config()->set(['xplora.documents.use_ai' => false, 'xplora.youtube.enabled' => false]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Algebra.txt', $source),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $topic = Topic::sole();
        $url = '/admin/topics/'.$topic->id.'/document/sync';

        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'completed');
        $topic->refresh();
        $body = $topic->lesson->sections()->orderBy('order')->pluck('body')->implode('');
        $this->assertSame("A coefficient is a numerical factor in an algebraic term.\n\nA polynomial combines mathematical terms with integer powers.\n\nWorked example: 3 + 4 = 7.", $body);
        $quiz = $topic->publishedEvaluation();
        $this->assertSame(3, $quiz->questions()->count());
        $choiceAnswers = $quiz->questions()->where('type', 'multiple_choice')->with('choices')->get()->map(fn ($question): string => $question->choices->firstWhere('is_correct', true)->label)->all();
        $this->assertSame(['coefficient', 'polynomial'], $choiceAnswers);
        $exam = app(GenerateTermAssessment::class)->handle($term);
        $this->assertNotNull($exam);
        $this->assertSame(6, $exam->questions()->count());
        $this->assertSame([], array_intersect($quiz->questions()->pluck('prompt')->all(), $exam->questions()->pluck('prompt')->all()));
        $numeric = $exam->questions()->where('type', 'numeric')->get()->pluck('correct_answer', 'prompt')->all();
        $this->assertSame('11', $numeric['Apply the operation from the module in two steps: (3 + 4) + 4 = ?']);
        $this->assertSame('10', $numeric['Apply the operation from the module in two steps: 3 + (3 + 4) = ?']);
        Http::assertNothingSent();
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    /** @return array<string, array{string}> */
    public static function unreadableModules(): array
    {
        return [
            'PDF character codes' => ['A polynomial (cid:123) combines terms with integer powers.'],
            'replacement characters' => ["A polynomial \u{FFFD} combines terms with integer powers."],
            'private font mapping' => ["A polynomial \u{E000} combines terms with integer powers."],
            'random consonants' => ['qzxv qzxr bxzw qzxv qzxr bxzw qzxv qzxr bxzw.'],
            'separated characters' => ['p o l y n o m i a l e q u a t i o n s q z x w.'],
            'garbled text with a valid calculation' => ['qzxv qzxr bxzw qzxv qzxr bxzw. 3 + 4 = 7.'],
            'corrupted final chunk' => [str_repeat("A polynomial combines mathematical terms with integer powers.\n\n", 400)."\n\nqzxv qzxr bxzw qzxv qzxr bxzw qzxv qzxr bxzw."],
        ];
    }

    #[DataProvider('unreadableModules')]
    public function test_unreadable_modules_report_a_clear_error_instead_of_publishing_gibberish(string $source): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        Http::preventStrayRequests();
        config()->set('xplora.documents.use_ai', false);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Unreadable.txt', $source),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $topic = Topic::sole();

        $this->postJson('/admin/topics/'.$topic->id.'/document/sync')->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertSame('failed', $topic->fresh()->document['status']);
        $this->assertStringContainsString('unreadable or corrupted characters', $topic->fresh()->document['error']);
        $this->assertFalse($topic->fresh()->isPublished());
        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('assessments', 0);
        Http::assertNothingSent();
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    public function test_source_questions_join_legacy_section_fragments_and_skip_garbled_passages(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready']]);
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->delete();
        $lesson->sections()->create(['body' => "Algebra concepts\nA poly", 'order' => 0]);
        $lesson->sections()->create(['body' => "nomial combines mathematical terms with integer powers.\n\n(cid:123) qzxv bxzw qzxv qzxr randomcharacters.\n\nAn equation relates numerical expressions to each other.\n\nIncorrect example: 3 + 4 = 9.", 'order' => 1]);

        $questions = app(SourceQuestionGenerator::class)->generate($topic, 50);

        $this->assertCount(2, $questions);
        $this->assertSame(['polynomial', 'equation'], array_map(fn (array $question): string => $question['choices'][$question['answer']], $questions));
        $this->assertStringNotContainsString('cid:', json_encode($questions));
        $this->assertStringNotContainsString('____', json_encode($questions));
    }

    public function test_pipeline_source_fallback_builds_a_small_quiz_from_clear_module_claims(): void
    {
        config()->set('xplora.documents.use_ai', false);
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready', 'pipeline_version' => 'source-v1']]);
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->create(['body' => implode(' ', [
            'This module is divided into three algebra sections.',
            'It is possible to check a solution by substitution.',
            'Students have to keep both equation sides balanced.',
            'We are comparing equivalent equations.',
            'The lesson is organized around solving equations.',
        ]), 'order' => 1]);

        $questions = app(SourceQuestionGenerator::class)->generate($topic, 10, completeQuiz: true);

        $this->assertCount(5, $questions);
        $this->assertContains('false', array_column($questions, 'answer'));
        $this->assertContains('true', array_column($questions, 'answer'));
        $this->assertSame($questions, array_values(array_unique($questions, SORT_REGULAR)));
    }

    public function test_rebuilding_legacy_quizzes_and_exams_keeps_historical_question_records(): void
    {
        config()->set('xplora.documents.use_ai', false);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['document' => ['status' => 'ready']]);
        $this->makePublishedLesson($topic);
        $old = $this->makeNumericQuestion($topic, '7', ['prompt' => 'Old module question']);
        $old->update(['assessment_only' => true]);
        $quiz = $this->makeEvaluation($topic, ['source_hash' => 'legacy-source-v1']);
        $this->attachQuestion($quiz, $old);
        $exam = $this->makeAssessment($term, [$old], ['source_hash' => 'legacy-final-exam-v1']);

        $updatedQuiz = app(GenerateTopicEvaluation::class)->handle($topic);
        $updatedExam = app(GenerateTermAssessment::class)->handle($term, $exam);

        $this->assertNotNull($updatedQuiz);
        $this->assertNotNull($updatedExam);
        $this->assertSame($quiz->id, $updatedQuiz->id);
        $this->assertSame($exam->id, $updatedExam->id);
        $this->assertFalse($updatedQuiz->questions()->whereKey($old->id)->exists());
        $this->assertFalse($updatedExam->questions()->whereKey($old->id)->exists());
        $this->assertModelExists($old);
    }

    public function test_corrupted_ai_output_preserves_the_previous_assessment(): void
    {
        config()->set(['xplora.documents.use_ai' => true, 'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key', 'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.model' => 'test', 'xplora.ai.fallback_models' => [], 'xplora.ai.max_attempts' => 1, 'xplora.evaluation.questions_per_topic' => 1]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['questions' => [
            ['type' => 'numeric', 'prompt' => 'Find the (cid:123) result of 3 + 4.', 'answer' => '7', 'explanation' => 'Add three and four.'],
        ]])]]]])]);
        $topic = $this->makeTopic($this->makeTerm());
        $this->makePublishedLesson($topic);
        $old = $this->makeNumericQuestion($topic, '7');
        $quiz = $this->makeEvaluation($topic, ['source_hash' => 'previous-source']);
        $this->attachQuestion($quiz, $old);

        $result = app(GenerateTopicEvaluation::class)->handle($topic, force: true);

        $this->assertNull($result);
        $this->assertSame([$old->id], $quiz->questions()->pluck('questions.id')->all());
        $this->assertSame('previous-source', $quiz->fresh()->source_hash);
        Http::assertSentCount(1);
    }

    public function test_linear_equation_questions_have_verified_answers_and_distinct_exam_applications(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready']]);
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->delete();
        $lesson->sections()->create(['body' => 'Solve these equations from the module: 2x + 4 = 10. 3y - 6 = 9. Impossible equation: 0z + 2 = 5.', 'order' => 0]);

        $generator = app(SourceQuestionGenerator::class);
        $quiz = $generator->generate($topic, 50);
        $exam = $generator->generate($topic, 100, finalExam: true);

        $this->assertSame(['3', '5'], array_column($quiz, 'answer'));
        $this->assertSame(['6', '13', '10', '14'], array_column($exam, 'answer'));
        $this->assertSame([], array_intersect(array_column($quiz, 'prompt'), array_column($exam, 'prompt')));
    }

    public function test_text_cleanup_preserves_math_symbols_and_splits_at_readable_boundaries(): void
    {
        $cleaner = app(DocumentTextCleaner::class);
        $text = "A poly-\nnomial uses powers. x-\ny = 2.\nAn equa\u{00AD}\ntion relates quantities. 3 − 2 = 1.\n\nRead the\ncomplete example.\n\n".str_repeat('Read the complete mathematical example. ', 20);

        $clean = $cleaner->clean($text);
        $parts = $cleaner->split($clean, 200);

        $this->assertStringContainsString('A polynomial uses powers.', $clean);
        $this->assertStringContainsString("x-\ny = 2", $clean);
        $this->assertStringContainsString('An equation relates quantities.', $clean);
        $this->assertStringContainsString('3 − 2 = 1.', $clean);
        $this->assertStringContainsString("Read the complete example.\n\n", $clean);
        $this->assertSame($clean, implode('', $parts));
        foreach (array_slice($parts, 0, -1) as $part) {
            $this->assertSame(1, preg_match('/\s$/u', $part));
        }
    }

    public function test_sparse_private_use_font_glyphs_are_cleaned_but_dense_glyph_corruption_is_rejected(): void
    {
        $cleaner = app(DocumentTextCleaner::class);
        $sentence = 'A polynomial combines mathematical terms with integer powers. ';
        $source = str_repeat($sentence, 100).'A polynomial'."\u{E000}".'equation combines terms. '.str_repeat($sentence, 100);

        $this->assertSame(str_replace("\u{E000}", ' ', $source), $cleaner->clean($source));
        $this->assertFalse($cleaner->garbled($cleaner->clean($source)));
        $this->assertTrue($cleaner->garbled(str_repeat("\u{E000}", 10)));
    }

    public function test_short_garbled_pdf_fragments_do_not_override_readable_lesson_text(): void
    {
        $cleaner = app(DocumentTextCleaner::class);
        $source = str_repeat('A polynomial combines mathematical terms with integer powers. ', 10)."\n\nqzxv qzxr";

        $this->assertFalse($cleaner->garbled($cleaner->clean($source)));
    }

    public function test_mixed_math_and_layout_words_do_not_override_a_readable_document(): void
    {
        $cleaner = app(DocumentTextCleaner::class);
        $sentence = 'A polynomial combines mathematical terms with integer powers. ';
        $source = str_repeat($sentence, 100)."\n\npolynomial qzxv equation qzxr combines bxzw.\n\n".str_repeat($sentence, 100);

        $this->assertFalse($cleaner->garbled($cleaner->clean($source)));
    }

    /** @return array<string, array{string, string}> */
    public static function readableDocuments(): array
    {
        return [
            'recoverable mojibake' => ['The studentâ€™s cafÃ© lesson uses â€œadditionâ€'."\u{009D}".' and subtraction.', 'The student’s café lesson uses “addition” and subtraction.'],
            'Cyrillic' => ['Урок объясняет сложение чисел и решение уравнений.', 'Урок объясняет сложение чисел и решение уравнений.'],
            'Chinese' => ['本课程介绍如何进行数学运算以及求解简单的方程。', '本课程介绍如何进行数学运算以及求解简单的方程。'],
            'long Chinese sentence without spaces' => ['本课程介绍如何进行数学运算以及求解简单的方程并通过实际例子来理解加法和减法的基本原理。', '本课程介绍如何进行数学运算以及求解简单的方程并通过实际例子来理解加法和减法的基本原理。'],
            'Hindi combining marks' => ['यह पाठ संख्याओं के जोड़ और घटाव को समझाता है।', 'यह पाठ संख्याओं के जोड़ और घटाव को समझाता है।'],
            'page breaks' => ["Addition combines numbers.\fSubtraction removes numbers.", "Addition combines numbers.\n\nSubtraction removes numbers."],
            'invisible word boundaries' => ["Read\u{200B}the\u{200B}complete example. A\u{2009}fraction\u{2002}represents\u{202F}a part.", 'Read the complete example. A fraction represents a part.'],
        ];
    }

    #[DataProvider('readableDocuments')]
    public function test_readable_documents_are_preserved_by_full_and_chunked_extraction(string $source, string $expected): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('lesson.txt', $source);
        $path = Storage::disk('local')->path('lesson.txt');
        $extractor = app(DocumentTextExtractor::class);

        $this->assertSame($expected, $extractor->extract($path, 'txt'));
        $this->assertSame($expected, implode('', iterator_to_array($extractor->chunks($path, 'txt'))));
    }

    public function test_encoded_text_remains_intact_across_stream_and_lesson_chunk_boundaries(): void
    {
        Storage::fake('local');
        $source = str_repeat("An equation relates numerical expressions. Café examples explain addition.\n\n", 1500);
        Storage::disk('local')->put('lesson.txt', mb_convert_encoding("\u{FEFF}".$source, 'UTF-16LE', 'UTF-8'));
        $path = Storage::disk('local')->path('lesson.txt');
        $extractor = app(DocumentTextExtractor::class);

        $this->assertSame(rtrim($source), $extractor->extract($path, 'txt'));
        $this->assertSame(rtrim($source), implode('', iterator_to_array($extractor->chunks($path, 'txt'))));
    }

    public function test_word_equations_and_text_run_spacing_survive_full_and_streamed_imports(): void
    {
        Storage::fake('local');
        $path = Storage::disk('local')->path('equations.docx');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::CREATE);
        $archive->addFromString('word/document.xml', <<<'XML'
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><w:body>
<w:p><w:r><w:t xml:space="preserve">Read the </w:t></w:r><w:r><w:t>complete</w:t></w:r><w:r><w:tab/><w:t>example.</w:t><w:cr/><w:t>Keep both sides equal.</w:t></w:r></w:p>
<w:p><w:r><w:t>Solve</w:t></w:r><m:oMath><m:r><m:t>2x + 4 = 10</m:t></m:r></m:oMath><w:r><w:t>for x.</w:t></w:r></w:p>
<w:p><w:r><w:t>Fraction:</w:t></w:r><m:oMath><m:f><m:num><m:r><m:t>1</m:t></m:r></m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f></m:oMath></w:p>
<w:p><w:r><w:t>Power:</w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>Root:</w:t></w:r><m:oMath><m:rad><m:deg/><m:e><m:r><m:t>9</m:t></m:r></m:e></m:rad></m:oMath></w:p>
</w:body></w:document>
XML);
        $archive->close();
        $extractor = app(DocumentTextExtractor::class);

        $full = $extractor->extract($path, 'docx');
        $streamed = implode('', iterator_to_array($extractor->chunks($path, 'docx')));

        foreach ([$full, $streamed] as $text) {
            $this->assertStringContainsString("Read the complete example.\nKeep both sides equal.", $text);
            $this->assertStringContainsString('Solve 2x + 4 = 10 for x.', $text);
            $this->assertStringContainsString('Fraction: (1)/(2)', $text);
            $this->assertStringContainsString('Power: x^(2)', $text);
            $this->assertStringContainsString('Root: sqrt(9)', $text);
        }
    }

    public function test_solving_questions_are_not_displaced_by_definition_recall(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready']]);
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->create(['order' => 1, 'body' => implode(' ', array_map(fn (int $number): string => $number.' + 3 = '.($number + 3).'.', range(1, 20)))]);

        $questions = app(SourceQuestionGenerator::class)->generate($topic, 15);

        $this->assertCount(15, $questions);
        $this->assertSame(['numeric'], array_values(array_unique(array_column($questions, 'type'))));
    }

    public function test_operator_games_use_verified_unambiguous_connections(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->create(['order' => 1, 'body' => 'Connect the symbols: 3 + 4 = 7. 8 - 3 = 5. Ambiguous: 2 + 2 = 4. Incorrect: 3 + 4 = 9.']);

        $rounds = app(RuleBasedGameGenerator::class)->generate($topic);

        $this->assertSame(['+', '-'], array_column($rounds, 'answer'));
        $this->assertSame(['Find the missing symbol: 3 □ 4 = 7', 'Find the missing symbol: 8 □ 3 = 5'], array_column($rounds, 'prompt'));
    }
}
