<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicActivity;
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

    public function test_module_stages_fail_over_when_the_primary_model_times_out(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.max_attempts' => 2]);
        $payloads = $this->payloads();
        Http::fake(['integrate.api.nvidia.com/*' => function ($request) use ($payloads) {
            $system = $request['messages'][0]['content'];
            $stage = str_contains($system, 'curriculum specialist') ? 0 : (str_contains($system, 'e-learning') ? 1 : 2);
            if ($stage < 2 && $request['model'] === config('xplora.ai.nvidia.module_model')) {
                return Http::failedConnection('cURL error 28: timed out');
            }

            return Http::response($this->response($payloads[$stage]));
        }]);
        $topic = $this->makeTopic($this->makeTerm());

        $evaluation = app(GenerateTopicModule::class)->handle($topic, fn () => null);

        $this->assertNotNull($evaluation);
        $this->assertSame(5, $evaluation->questions()->count());
        $this->assertNotEmpty($topic->fresh()->lesson->sections);
        Http::assertSentCount(5);
    }

    public function test_assessment_is_capped_at_twenty_and_uses_two_parallel_batches(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.nvidia.fallback_models' => [],
            'xplora.evaluation.questions_per_topic' => 50, 'xplora.ai.quiz_batch_size' => 15, 'xplora.ai.quiz_concurrency' => 3]);
        $payloads = $this->payloads();
        Http::fake(['integrate.api.nvidia.com/*' => function ($request) use ($payloads) {
            $system = $request['messages'][0]['content'];
            if (str_contains($system, 'curriculum specialist')) {
                return Http::response($this->response($payloads[0]));
            }
            if (str_contains($system, 'e-learning')) {
                return Http::response($this->response($payloads[1]));
            }
            preg_match('/exactly (\d+)/', $system, $match);
            $size = (int) $match[1];
            $context = json_decode($request['messages'][1]['content'], true);
            $questions = [];
            for ($index = 0; $index < $size; $index++) {
                $number = $context['batch'] * 20 + $index;
                $questions[] = ['question_id' => $index + 1, 'cognitive_level' => ['Remembering', 'Understanding', 'Application'][$index % 3],
                    'question' => 'Solve x + '.$number.' = '.($number + 5).'.', 'options' => ['3', '4', '5', '6'],
                    'correct_option_index' => 2, 'explanation' => 'Subtract '.$number.' from both sides to obtain x = 5.'];
            }

            return Http::response($this->response(['quiz_title' => 'Algebra', 'total_questions' => $size, 'questions' => $questions]));
        }]);
        $topic = $this->makeTopic($this->makeTerm());
        $evaluation = app(GenerateTopicModule::class)->handle($topic, fn () => null);

        $this->assertNotNull($evaluation);
        $this->assertSame(20, $evaluation->questions()->count());
        $this->assertSame(20, $evaluation->questions()->pluck('prompt')->unique()->count());
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'curriculum specialist')
            && $request['model'] === config('xplora.ai.nvidia.module_model'));
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'e-learning')
            && $request['model'] === config('xplora.ai.nvidia.module_model'));
        Http::assertSentCount(4);
    }

    public function test_incomplete_or_oversized_minigames_cannot_save_a_partial_module(): void
    {
        foreach ([9, 21] as $count) {
            $payloads = $this->payloads();
            $cards = $payloads[1]['mini_games']['flashcards'];
            $payloads[1]['mini_games']['flashcards'] = array_slice(array_merge($cards, $cards, $cards), 0, $count);
            Http::fake(['ai.example.test/*' => Http::sequence()
                ->push($this->response($payloads[0]))->push($this->response($payloads[1]))]);

            $this->assertNull(app(GenerateTopicModule::class)->handle($this->makeTopic($this->makeTerm()), fn () => null));
            $this->assertDatabaseCount('lessons', 0);
            $this->assertDatabaseCount('activities', 0);
            $this->assertDatabaseCount('questions', 0);
        }
    }

    public function test_numeric_choices_bloom_aliases_and_repeated_display_ids_are_normalized_without_retry(): void
    {
        $payloads = $this->payloads();
        foreach ($payloads[2]['questions'] as $index => &$question) {
            $question['question_id'] = 1;
            $question['cognitive_level'] = ['Recall', 'Comprehension', 'Applying'][$index % 3];
            $question['question'] = 'Calculate '.($index + 1).' + 4.';
            $question['options'] = ['A' => $index + 3, 'B' => $index + 4, 'C' => $index + 5, 'D' => $index + 6];
            $question['correct_option_index'] = '2';
            $question['explanation'] = 'Adding 4 gives '.($index + 5).'.';
        }
        unset($question);
        unset($payloads[2]['quiz_title']);
        $this->fakePipeline($payloads);

        $evaluation = app(GenerateTopicModule::class)->handle($this->makeTopic($this->makeTerm()), fn () => null);

        $this->assertNotNull($evaluation);
        $this->assertSame(5, $evaluation->questions()->count());
        $question = $evaluation->questions()->orderBy('id')->first();
        $this->assertEqualsCanonicalizing(['3', '4', '5', '6'], $question->choices()->pluck('label')->all());
        $this->assertSame('5', $question->choices()->where('is_correct', true)->value('label'));
        Http::assertSentCount(3);
    }

    public function test_addition_topic_finishes_when_the_assessment_provider_times_out(): void
    {
        config(['xplora.evaluation.questions_per_topic' => 20]);
        $payloads = $this->payloads();
        $payloads[0]['main_topic'] = 'Addition';
        foreach ($payloads[0]['key_concepts'] as &$concept) {
            $concept['concept_name'] = 'Addition of Integers';
            $concept['definition'] = 'Combine integers by adding their signed values.';
            $concept['example'] = '-5 + 3 = -2';
        }
        unset($concept);
        $payloads[1]['lessons'][0]['title'] = 'Adding Integers';
        $payloads[1]['lessons'][0]['content_markdown'] = 'Add integers by combining their signed values. When signs differ, subtract magnitudes and keep the sign of the larger magnitude. For example, -5 + 3 = -2. Check by subtracting 3 from -2 to obtain -5.';
        Http::fake(['ai.example.test/*' => Http::sequence()
            ->push($this->response($payloads[0]))->push($this->response($payloads[1]))->pushFailedConnection()]);
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Addition']);

        $evaluation = app(GenerateTopicModule::class)->handle($topic, fn () => null);

        $this->assertNotNull($evaluation);
        $this->assertSame(20, $evaluation->questions()->count());
        $this->assertSame(20, $evaluation->questions()->pluck('prompt')->unique()->count());
        $this->assertSame(20, $topic->activities()->first()->configuration['verified_math_questions']);
        Http::assertSentCount(3);
    }

    public function test_game_item_count_is_bounded_between_ten_and_twenty(): void
    {
        config(['xplora.ai.rounds' => 1]);
        $this->assertSame(10, GenerateTopicActivity::roundLimit());
        config(['xplora.ai.rounds' => 100]);
        $this->assertSame(20, GenerateTopicActivity::roundLimit());
    }

    public function test_repeated_question_does_not_discard_fresh_questions_from_the_same_batch(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.evaluation.questions_per_topic' => 10,
            'xplora.ai.quiz_batch_size' => 5, 'xplora.ai.quiz_concurrency' => 2]);
        $payloads = $this->payloads();
        Http::fake(['integrate.api.nvidia.com/*' => function ($request) use ($payloads) {
            $system = $request['messages'][0]['content'];
            if (str_contains($system, 'curriculum specialist')) {
                return Http::response($this->response($payloads[0]));
            }
            if (str_contains($system, 'e-learning')) {
                return Http::response($this->response($payloads[1]));
            }
            preg_match('/exactly (\d+)/', $system, $match);
            $size = (int) $match[1];
            $context = json_decode($request['messages'][1]['content'], true);
            $quiz = $payloads[2];
            $quiz['total_questions'] = $size;
            $quiz['questions'] = array_slice($quiz['questions'], 0, $size);
            foreach ($quiz['questions'] as $index => &$question) {
                $batch = $context['batch'] === 2 && $index === 0 ? 1 : $context['batch'];
                $question['question'] = 'Practice '.$batch.'-'.$index.': '.$question['question'];
            }

            return Http::response($this->response($quiz));
        }]);
        $evaluation = app(GenerateTopicModule::class)->handle($this->makeTopic($this->makeTerm()), fn () => null);

        $this->assertNotNull($evaluation);
        $this->assertSame(10, $evaluation->questions()->count());
        $this->assertSame(10, $evaluation->questions()->pluck('prompt')->unique()->count());
        Http::assertSentCount(5);
    }

    public function test_prompt_runs_all_three_stages_and_publishes_a_complete_module(): void
    {
        Storage::fake('local');
        $this->fakePipeline();
        $admin = User::factory()->contentAdmin()->create();

        $this->actingAs($admin)->post('/admin/topics', ['term_id' => $this->makeTerm()->id,
            'title' => 'Geometry', 'short_description' => 'Teach plane shapes and their properties.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $topic = Topic::sole();
        $this->assertSame(ContentStatus::Published, $topic->status);
        $this->assertNull($topic->document);
        $this->assertSame(5, $topic->publishedEvaluation()->questions()->count());
        $this->assertCount(10, $topic->publishedActivity()->rounds());
        $this->assertCount(10, $topic->publishedActivity()->configuration['mini_games']['flashcards']);
        $this->assertSame(GenerateTopicEvaluation::sourceHash($topic), $topic->publishedEvaluation()->source_hash);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'psychometrician')
            && str_contains($request['messages'][1]['content'], 'key_concepts') && str_contains($request['messages'][1]['content'], 'content_markdown'));

        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$topic->term->slug.'/'.$topic->slug)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('activity.flashcards', 10)->missing('activity.rounds.0.answer'));
        $answers = array_column($topic->publishedActivity()->rounds(), 'answer');
        $this->postJson('/learn/'.$topic->term->slug.'/'.$topic->slug.'/activity', ['answers' => $answers])
            ->assertOk()->assertJsonPath('result.score', 10)->assertJsonPath('result.completed', true);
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
            'string_index' => $quiz['questions'][0]['correct_option_index'] = 'first',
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
        $topic = $this->makeTopic($this->makeTerm(), ['status' => 'draft']);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics/'.$topic->id.'/document', [
            'document' => UploadedFile::fake()->createWithContent('Broken.txt', str_repeat('(cid:123) (cid:456) (cid:789) ', 40))])->assertRedirect();

        $topic->refresh();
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

    public function test_nvidia_is_preferred_and_uses_its_own_key_and_accepts_fenced_json(): void
    {
        config()->set('xplora.ai.nvidia.api_key', 'nvidia-test-key');
        Http::fake(['ai.example.test/*' => Http::response([], 429), 'integrate.api.nvidia.com/*' => Http::response([
            'choices' => [['message' => ['content' => "```json\n{\"valid\":true}\n```"], 'finish_reason' => 'stop']],
        ])]);

        $this->assertSame(['valid' => true], app(AiClient::class)->json('Return JSON', 'Reference'));

        Http::assertSent(fn ($request): bool => $request->url() === 'https://integrate.api.nvidia.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer nvidia-test-key'));
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'ai.example.test'));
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
        $concepts = ['is_math' => true, 'main_topic' => 'Geometry', 'summary' => 'Identify plane shapes by their properties.', 'key_concepts' => [], 'common_misconceptions' => ['A rectangle need not have four equal sides.']];
        $games = ['flashcards' => [], 'matching_game' => []];
        foreach ($terms as $index => $term) {
            $concepts['key_concepts'][] = ['concept_name' => $term, 'definition' => $definitions[$index], 'example' => 'Identify a '.$term, 'importance' => 'Classify shapes accurately'];
            $games['flashcards'][] = ['card_id' => $index + 1, 'term' => $term, 'definition' => $definitions[$index], 'hint' => 'Think about the sides and angles'];
            $games['matching_game'][] = ['pair_id' => $index + 1, 'item' => $term, 'match' => $definitions[$index]];
        }
        for ($index = count($games['flashcards']); $index < 10; $index++) {
            $games['flashcards'][] = ['card_id' => $index + 1, 'term' => 'Shape practice '.$index, 'definition' => 'Compare the sides of a square.', 'hint' => 'Count the sides'];
            $games['matching_game'][] = ['pair_id' => $index + 1, 'item' => 'Match shape '.$index, 'match' => 'Square example '.$index];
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
