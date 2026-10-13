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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class ModuleContentQualityTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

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
}
