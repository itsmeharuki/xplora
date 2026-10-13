<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicEvaluation;
use App\Actions\GenerateTopicModule;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\AiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TopicModulePipelineTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['xplora.ai.pipeline' => true, 'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key',
            'xplora.ai.nvidia.api_key' => null, 'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.ai.model' => 'test',
            'xplora.ai.max_attempts' => 1, 'xplora.evaluation.questions_per_topic' => 5]);
        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_upload_runs_all_three_stages_and_publishes_a_complete_module(): void
    {
        Storage::fake('local');
        $this->fakePipeline();
        $admin = User::factory()->contentAdmin()->create();

        $this->actingAs($admin)->post('/admin/topics', ['term_id' => $this->makeTerm()->id,
            'document' => UploadedFile::fake()->createWithContent('Geometry.txt', 'A square has four equal sides. A triangle has three sides. A circle is round. A rectangle has four right angles.')])
            ->assertRedirect()->assertSessionHasNoErrors();

        $topic = Topic::sole();
        $this->assertSame(ContentStatus::Published, $topic->status);
        $this->assertSame('v1', $topic->document['pipeline_version']);
        $this->assertFalse($topic->document['auto_publish']);
        $this->assertSame(5, $topic->publishedEvaluation()->questions()->count());
        $this->assertCount(4, $topic->publishedActivity()->rounds());
        $this->assertCount(4, $topic->publishedActivity()->configuration['mini_games']['flashcards']);
        $this->assertSame(GenerateTopicEvaluation::sourceHash($topic), $topic->publishedEvaluation()->source_hash);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'psychometrician')
            && str_contains($request['messages'][1]['content'], 'key_concepts') && str_contains($request['messages'][1]['content'], 'content_markdown'));

        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$topic->term->slug.'/'.$topic->slug)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('activity.flashcards', 4)->missing('activity.rounds.0.answer'));
        $answers = array_column($topic->publishedActivity()->rounds(), 'answer');
        $this->postJson('/learn/'.$topic->term->slug.'/'.$topic->slug.'/activity', ['answers' => $answers])
            ->assertOk()->assertJsonPath('result.score', 4)->assertJsonPath('result.completed', true);
    }

    public function test_provider_failure_uses_uploaded_source_to_finish_lesson_quiz_and_game(): void
    {
        $admin = User::factory()->contentAdmin()->create();
        $topic = $this->makeTopic($this->makeTerm(), ['document' => [
            'status' => 'ready', 'path' => 'module.txt', 'auto_publish' => false,
            'source_input' => ['title' => 'Algebra', 'lesson' => ['sections' => [[
                'title' => 'Key definitions',
                'body' => 'A polynomial is an expression with variable terms. A monomial is a single term. A binomial has two terms. A trinomial has three terms. The degree is the largest exponent in a polynomial. A coefficient is a number multiplied by a variable. A constant is a number without a variable.',
            ]]]],
        ]]);
        Http::fake(['ai.example.test/*' => Http::response([], 429)]);
        config()->set('queue.default', 'deferred');
        $job = new GenerateLearningContent('generation-test', $admin->id, 'lesson', $topic->id, ['document' => true, 'force' => true]);

        app()->call([$job, 'handle']);

        $topic->refresh();
        $this->assertSame('source-v1', $topic->document['pipeline_version'] ?? null, json_encode(Cache::get('generation:generation-test')));
        $this->assertNotEmpty($topic->lesson->sections);
        $this->assertGreaterThanOrEqual(5, $topic->evaluations()->first()->questions()->count());
        $this->assertNotEmpty($topic->activities()->first()->rounds());
        $this->assertSame('completed', Cache::get('generation:generation-test')['status']);
        Http::assertSentCount(1);
    }

    public function test_failed_assessment_preserves_existing_lesson_and_resumes_saved_stages(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $lesson = $this->makePublishedLesson($topic);
        $original = $lesson->sections()->first()->body;
        $quiz = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($quiz, $question);
        $payloads = $this->payloads();
        Http::fake(['ai.example.test/*' => Http::sequence()->push($this->response($payloads[0]))->push($this->response($payloads[1]))->push([], 503)->push($this->response($payloads[2]))]);

        $this->assertNull(app(GenerateTopicModule::class)->handle($topic, fn () => null));

        $this->assertSame($original, $lesson->sections()->first()->body);
        $this->assertSame([$question->id], $quiz->questions()->pluck('questions.id')->all());
        $this->assertDatabaseCount('activities', 0);
        Http::assertSentCount(3);

        $result = app(GenerateTopicModule::class)->handle($topic->fresh(), fn () => null);

        $this->assertNotNull($result);
        $this->assertSame(5, $result->questions()->count());
        $this->assertModelExists($question);
        Http::assertSentCount(4);
    }

    #[DataProvider('invalidQuizzes')]
    public function test_invalid_assessment_never_creates_partial_content(string $defect): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $payloads = $this->payloads();
        $quiz = &$payloads[2];
        match ($defect) {
            'duplicate_options' => $quiz['questions'][0]['options'][1] = $quiz['questions'][0]['options'][0],
            'dummy_option' => $quiz['questions'][0]['options'][1] = 'All of the above',
            'wrong_index' => $quiz['questions'][0]['correct_option_index'] = 4,
            'string_index' => $quiz['questions'][0]['correct_option_index'] = '0',
            'missing_question' => array_pop($quiz['questions']),
            'duplicate_prompt' => $quiz['questions'][1]['question'] = $quiz['questions'][0]['question'],
            'missing_levels' => $quiz['questions'] = array_map(fn (array $item): array => [...$item, 'cognitive_level' => 'Remembering'], $quiz['questions']),
        };
        $this->fakePipeline($payloads);

        $this->assertNull(app(GenerateTopicModule::class)->handle($topic, fn () => null));

        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public static function invalidQuizzes(): array
    {
        return array_combine(['duplicate_options', 'dummy_option', 'wrong_index', 'string_index', 'missing_question', 'duplicate_prompt', 'missing_levels'],
            array_map(fn (string $value): array => [$value], ['duplicate_options', 'dummy_option', 'wrong_index', 'string_index', 'missing_question', 'duplicate_prompt', 'missing_levels']));
    }

    public function test_source_edits_during_generation_do_not_get_overwritten(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $this->fakePipeline();

        try {
            app(GenerateTopicModule::class)->handle($topic, function (string $message, int $progress) use ($topic): void {
                if ($progress === 95) {
                    $topic->update(['learning_objective' => 'New teacher objective']);
                }
            });
            $this->fail('Expected the changed source to stop generation.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('topic changed', $exception->getMessage());
        }

        $this->assertSame('New teacher objective', $topic->fresh()->learning_objective);
        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('questions', 0);
    }

    #[DataProvider('invalidFoundations')]
    public function test_invalid_concepts_or_games_stop_the_pipeline_before_assessment(string $defect): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $payloads = $this->payloads();
        if ($defect === 'missing_concepts') {
            $payloads[0]['key_concepts'] = [];
        } elseif ($defect === 'duplicate_match') {
            $payloads[1]['mini_games']['matching_game'][1]['match'] = $payloads[1]['mini_games']['matching_game'][0]['match'];
        } else {
            $payloads[1]['mini_games']['flashcards'] = [];
        }
        $this->fakePipeline($payloads);

        $this->assertNull(app(GenerateTopicModule::class)->handle($topic, fn () => null));

        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('questions', 0);
        Http::assertNotSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'psychometrician'));
    }

    public static function invalidFoundations(): array
    {
        return ['concept extraction' => ['missing_concepts'], 'ambiguous matching' => ['duplicate_match'], 'missing flashcards' => ['missing_flashcards']];
    }

    public function test_unreadable_upload_fails_without_calling_the_provider(): void
    {
        Storage::fake('local');
        Http::fake();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', ['term_id' => $this->makeTerm()->id,
            'document' => UploadedFile::fake()->createWithContent('Broken.txt', str_repeat('(cid:123) (cid:456) (cid:789) ', 40))])->assertRedirect();

        $topic = Topic::sole();
        $this->assertSame('failed', $topic->document['status']);
        $this->assertSame(ContentStatus::Draft, $topic->status);
        $this->assertDatabaseCount('lessons', 0);
        $this->assertDatabaseCount('questions', 0);
        Http::assertNothingSent();
    }

    public function test_generated_long_lessons_remain_editable_through_the_existing_save_form(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $payloads = $this->payloads();
        $payloads[1]['lessons'][0]['content_markdown'] = str_repeat('A square has four equal sides and four right angles. Compare the sides before classifying the shape. ', 70);
        $this->fakePipeline($payloads);
        app(GenerateTopicModule::class)->handle($topic, fn () => null);
        $lesson = $topic->fresh()->lesson;
        Bus::fake([GenerateLearningContent::class]);

        $this->actingAs(User::factory()->contentAdmin()->create())->put('/admin/topics/'.$topic->id.'/lesson', [
            'title' => $lesson->title, 'introduction' => $lesson->introduction, 'status' => 'published',
            'sections' => $lesson->sections->map(fn ($section): array => ['title' => $section->title, 'body' => $section->body])->all(),
            'auto_video' => false, 'background' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertCount(2, $lesson->sections);
        Bus::assertDispatched(GenerateLearningContent::class);
    }

    public function test_truncated_provider_json_is_rejected_even_if_it_decodes(): void
    {
        Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => '{"valid":true}'], 'finish_reason' => 'length']]])]);
        $client = app(AiClient::class);

        $this->assertNull($client->json('Return JSON', 'Reference'));

        $this->assertStringContainsString('incomplete', $client->failureMessage() ?? '');
    }

    public function test_sync_queues_a_single_job_and_never_calls_ai_in_the_http_request(): void
    {
        config()->set('queue.default', 'database');
        Bus::fake([GenerateLearningContent::class]);
        Http::fake();
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft', 'document' => ['status' => 'ready', 'path' => 'module.txt', 'auto_publish' => true]]);
        $admin = User::factory()->contentAdmin()->create();

        $this->actingAs($admin)->postJson('/admin/topics/'.$topic->id.'/document/sync')->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('background', true);
        $this->postJson('/admin/topics/'.$topic->id.'/document/sync')->assertOk()->assertJsonPath('status', 'running');

        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        Http::assertNothingSent();
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_provider_fallback_uses_its_own_key_and_accepts_fenced_json(): void
    {
        config()->set('xplora.ai.nvidia.api_key', 'nvidia-test-key');
        Http::fake(['ai.example.test/*' => Http::response([], 429), 'integrate.api.nvidia.com/*' => Http::response([
            'choices' => [['message' => ['content' => "```json\n{\"valid\":true}\n```"], 'finish_reason' => 'stop']],
        ])]);

        $this->assertSame(['valid' => true], app(AiClient::class)->json('Return JSON', 'Reference'));

        Http::assertSent(fn ($request): bool => $request->url() === 'https://integrate.api.nvidia.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer nvidia-test-key'));
        Http::assertSentCount(2);
    }

    /** @param list<array<string, mixed>>|null $payloads */
    private function fakePipeline(?array $payloads = null): void
    {
        $sequence = Http::sequence();
        foreach ($payloads ?? $this->payloads() as $data) {
            $sequence->push($this->response($data));
        }
        Http::fake(['ai.example.test/*' => $sequence]);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function response(array $payload): array
    {
        return ['choices' => [['message' => ['content' => json_encode($payload, JSON_THROW_ON_ERROR)], 'finish_reason' => 'stop']]];
    }

    /** @return list<array<string, mixed>> */
    private function payloads(): array
    {
        $terms = ['Square', 'Triangle', 'Circle', 'Rectangle'];
        $definitions = ['Four equal sides and right angles', 'Three sides', 'Round boundary with constant radius', 'Four right angles and opposite sides equal'];
        $concepts = ['main_topic' => 'Geometry', 'summary' => 'Identify plane shapes by their properties.', 'key_concepts' => [], 'common_misconceptions' => ['A rectangle need not have four equal sides.']];
        $games = ['flashcards' => [], 'matching_game' => []];
        foreach ($terms as $index => $term) {
            $concepts['key_concepts'][] = ['concept_name' => $term, 'definition' => $definitions[$index], 'example' => 'Identify a '.$term, 'importance' => 'Classify shapes accurately'];
            $games['flashcards'][] = ['card_id' => $index + 1, 'term' => $term, 'definition' => $definitions[$index], 'hint' => 'Think about the sides and angles'];
            $games['matching_game'][] = ['pair_id' => $index + 1, 'item' => $term, 'match' => $definitions[$index]];
        }
        $module = ['lessons' => [['lesson_id' => 1, 'title' => 'Recognizing shapes', 'description' => 'Compare shape properties.',
            'content_markdown' => 'A square has four equal sides and four right angles. A triangle has three sides. A circle is round. A rectangle has four right angles and equal opposite sides.',
            'key_takeaways' => ['Compare sides and angles to classify each shape.']]], 'mini_games' => $games];
        $quiz = ['quiz_title' => 'Geometry quiz', 'total_questions' => 5, 'questions' => []];
        foreach (['Which shape has three sides?', 'Why is a square also a rectangle?', 'Which shape describes a round coin?', 'Which shape has four equal sides and right angles?', 'A door has opposite sides equal and right angles. Which shape is it?'] as $index => $prompt) {
            $quiz['questions'][] = ['question_id' => $index + 1, 'cognitive_level' => ['Remembering', 'Understanding', 'Application'][$index % 3],
                'question' => $prompt, 'options' => $terms, 'correct_option_index' => [1, 0, 2, 0, 3][$index],
                'explanation' => 'Compare each option with the stated properties: squares have equal sides and right angles; triangles have three sides; circles have a constant radius; rectangles have equal opposite sides and right angles.'];
        }

        return [$concepts, $module, $quiz];
    }
}
