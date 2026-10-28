<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicEvaluation;
use App\Models\Assessment;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AutomaticTopicEvaluationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set([
            'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://ai.example.test/v1',
            'xplora.evaluation.questions_per_topic' => 20,
        ]);
        Http::preventStrayRequests();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function questions(string $prefix = ''): array
    {
        return array_map(fn (int $number): array => match ($number % 3) {
            0 => ['type' => 'numeric', 'prompt' => $prefix."Solve x + {$number} = ".($number + 5).'.', 'answer' => '5', 'explanation' => 'Subtract the constant from both sides.'],
            1 => ['type' => 'true_false', 'prompt' => $prefix."{$number} + 0 equals {$number}.", 'answer' => 'true', 'explanation' => 'Adding zero does not change the value.'],
            default => ['type' => 'multiple_choice', 'prompt' => $prefix."Which value solves x + {$number} = ".($number + 5).'?', 'choices' => ['3', '4', '5', '6'], 'answer' => 2, 'explanation' => 'The missing value is 5.'],
        }, range(1, 20));
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @return array<string, mixed>
     */
    private function response(array $questions): array
    {
        return ['choices' => [['message' => ['content' => json_encode(['questions' => $questions])]]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function topicPayload(int $termId, string $status = 'published'): array
    {
        return [
            'term_id' => $termId, 'title' => 'Linear equations', 'short_description' => 'Algebra foundations',
            'learning_objective' => 'Solve one-step equations.', 'estimated_minutes' => 20,
            'order' => 1, 'status' => $status,
        ];
    }

    public function test_saving_an_existing_manual_topic_creates_twenty_questions_and_a_term_assessment_without_a_lesson(): void
    {
        Http::fake(['ai.example.test/*' => fn ($request) => Http::response($this->response(
            str_contains($request['messages'][0]['content'], 'FINAL EXAM')
                ? [...$this->questions('Advanced A: '), ...$this->questions('Advanced B: ')]
                : $this->questions()
        ))]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create());

        $existing = $this->makeTopic($term, $this->topicPayload($term->id));
        $this->put('/admin/topics/'.$existing->id, $this->topicPayload($term->id))->assertRedirect()->assertSessionHas('success');

        $topic = Topic::sole();
        $evaluation = $topic->evaluations()->sole();
        $this->assertSame('ai', $evaluation->generator);
        $this->assertCount(20, $evaluation->questions()->get());
        $this->assertSame(0, $topic->questions()->count());
        $this->assertNull($topic->lesson()->first());
        $this->assertSame(40, Assessment::sole()->questions()->count());
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][1]['content'], 'Linear equations')
            && str_contains($request['messages'][1]['content'], 'Solve one-step equations.')
            && $request['max_tokens'] >= 6000);

        $this->get("/admin/topics/{$topic->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('questions', 20)->where('evaluation.questions_count', 20)
            ->where('evaluation.generator', 'ai')->where('evaluation.is_current', true));
        $this->put("/admin/topics/{$topic->id}", $this->topicPayload($term->id))->assertRedirect();
        Http::assertSentCount(2);
        $this->assertDatabaseCount('questions', 60);
    }

    public function test_evaluation_prompts_follow_question_order_when_selecting_only_prompts(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $evaluation = $this->makeEvaluation($topic);
        $last = $this->makeNumericQuestion($topic, '2', ['prompt' => 'Last prompt']);
        $first = $this->makeNumericQuestion($topic, '1', ['prompt' => 'First prompt']);
        $this->attachQuestion($evaluation, $last, 1);
        $this->attachQuestion($evaluation, $first, 0);

        $this->assertSame(['First prompt', 'Last prompt'], $evaluation->questions()->pluck('prompt')->all());
    }

    public function test_assessment_prompts_follow_question_order_when_selecting_only_prompts(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $assessment = $term->assessments()->create([
            'title' => 'Ordered assessment', 'passing_score' => 60, 'status' => 'published',
        ]);
        $last = $this->makeNumericQuestion($topic, '2', ['prompt' => 'Last prompt']);
        $first = $this->makeNumericQuestion($topic, '1', ['prompt' => 'First prompt']);
        $assessment->questions()->attach([
            $last->id => ['topic_id' => $topic->id, 'order' => 1, 'points' => 1],
            $first->id => ['topic_id' => $topic->id, 'order' => 0, 'points' => 1],
        ]);

        $this->assertSame(['First prompt', 'Last prompt'], $assessment->questions()->pluck('prompt')->all());
    }

    public function test_saving_a_lesson_automatically_creates_a_playable_topic_evaluation_and_hides_answers_from_students(): void
    {
        Http::fake(['ai.example.test/*' => Http::response($this->response($this->questions()))]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['title' => 'Linear equations']);
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->put("/admin/topics/{$topic->id}/lesson", [
            'title' => 'Solving equations', 'introduction' => 'Keep both sides balanced.', 'status' => 'published',
            'sections' => [['title' => 'Applications', 'body' => 'Use equations to budget a school trip.']], 'auto_video' => false,
        ])->assertRedirect();

        $evaluation = $topic->evaluations()->sole();
        $this->assertSame(20, $evaluation->questions()->count());
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][1]['content'], 'Use equations to budget a school trip.'));
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->prepareQuizFor($student, $topic);
        $this->actingAs($student)->get("/learn/{$term->slug}/{$topic->slug}/evaluation")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('questions', 20)
                ->missing('questions.0.correct_answer')->missing('questions.0.explanation')
                ->missing('questions.1.choices.0.is_correct'));
        $answers = $evaluation->questions()->with('choices')->get()->mapWithKeys(fn ($question): array => [
            $question->id => $question->type->value === 'multiple_choice'
                ? (string) $question->choices->firstWhere('is_correct', true)->id
                : $question->correct_answer,
        ])->all();
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", ['answers' => $answers])->assertRedirect();
        $this->assertDatabaseHas('evaluation_attempts', ['evaluation_id' => $evaluation->id, 'user_id' => $student->id, 'percentage' => 100]);
    }

    public function test_regeneration_preserves_manual_questions_and_results_but_rejects_old_form_answers(): void
    {
        $sequence = 0;
        Http::fake(['ai.example.test/*' => function () use (&$sequence) {
            return Http::response($this->response($this->questions('Set '.(++$sequence).': ')));
        }]);
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $existing = $this->makeTopic($term, $this->topicPayload($term->id));
        $this->actingAs($admin)->put('/admin/topics/'.$existing->id, $this->topicPayload($term->id))->assertRedirect();
        $topic = Topic::sole();
        $evaluation = $topic->evaluations()->sole();
        $manual = $this->makeNumericQuestion($topic, '5', ['prompt' => 'A manually curated question.']);
        $this->attachQuestion($evaluation, $manual, 20);
        $oldQuestions = $evaluation->questions()->with('choices')->get();
        $oldQuestion = $oldQuestions->first();
        $answers = $oldQuestions->mapWithKeys(fn ($question): array => [
            $question->id => $question->type->value === 'multiple_choice'
                ? (string) $question->choices->firstWhere('is_correct', true)->id : $question->correct_answer,
        ])->all();
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->post("/learn/{$term->slug}/{$topic->slug}/evaluation", ['answers' => $answers])->assertRedirect();
        $attempt = $student->evaluationAttempts()->sole();

        $this->actingAs($admin)->put("/admin/topics/{$topic->id}/evaluation", [
            'title' => $evaluation->title, 'status' => 'published', 'passing_score' => 60, 'regenerate' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(21, $evaluation->questions()->count());
        $this->assertTrue($evaluation->questions()->whereKey($manual->id)->exists());
        $this->assertFalse($evaluation->questions()->whereKey($oldQuestion->id)->exists());
        $this->assertModelExists($oldQuestion);
        $this->assertSame($oldQuestion->prompt, $attempt->answers()->where('question_id', $oldQuestion->id)->sole()->question_prompt);
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][1]['content'], 'Use different questions from these previous prompts'));
        $this->actingAs($student)->post("/learn/{$term->slug}/{$topic->slug}/evaluation", ['answers' => $answers])
            ->assertSessionHasErrors('answers');
        $this->assertSame(1, $student->evaluationAttempts()->count());
    }

    public function test_failed_generation_keeps_saved_topic_content_and_old_questions_but_blocks_an_outdated_evaluation(): void
    {
        Http::fake(['ai.example.test/*' => Http::sequence()
            ->push($this->response($this->questions()))->pushStatus(503)->pushStatus(503)]);
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $existing = $this->makeTopic($term, $this->topicPayload($term->id));
        $this->actingAs($admin)->put('/admin/topics/'.$existing->id, $this->topicPayload($term->id))->assertRedirect();
        $topic = Topic::sole();
        $oldIds = $topic->evaluations()->sole()->questions()->pluck('questions.id')->all();

        $this->put("/admin/topics/{$topic->id}", [
            ...$this->topicPayload($term->id), 'title' => 'Quadratic equations',
        ])->assertRedirect();

        $this->assertSame('Quadratic equations', $topic->fresh()->title);
        $this->assertSame($oldIds, $topic->evaluations()->sole()->questions()->pluck('questions.id')->all());
        $this->get("/admin/topics/{$topic->id}/edit")->assertInertia(fn (Assert $page) => $page->where('evaluation.is_current', false));
        $this->actingAs($this->unlockTermsFor(User::factory()->create()))
            ->get("/learn/{$term->slug}/{$topic->fresh()->slug}/evaluation")->assertForbidden();
    }

    #[TestWith(['duplicate'])]
    #[TestWith(['invalid_choice'])]
    #[TestWith(['incomplete'])]
    public function test_invalid_ai_questions_do_not_create_a_partial_evaluation(string $failure): void
    {
        $questions = $this->questions();
        if ($failure === 'duplicate') {
            $questions[1] = [...$questions[0], 'prompt' => ' '.mb_strtoupper($questions[0]['prompt']).' '];
        } elseif ($failure === 'invalid_choice') {
            $questions[1]['answer'] = 8;
        } else {
            array_pop($questions);
        }
        Http::fake(['ai.example.test/*' => Http::response($this->response($questions))]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create());

        $existing = $this->makeTopic($term, $this->topicPayload($term->id));
        $this->put('/admin/topics/'.$existing->id, $this->topicPayload($term->id))->assertRedirect();

        $this->assertDatabaseCount('topics', 1);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('evaluations', 0);
        $this->assertDatabaseCount('assessments', 0);
    }

    public function test_rate_limited_regeneration_explains_the_failure_and_preserves_questions(): void
    {
        Http::fake(['ai.example.test/*' => Http::sequence()
            ->push($this->response($this->questions()))
            ->push(['error' => ['message' => 'Provider returned error']], 429)]);
        $topic = $this->makeTopic($this->makeTerm());
        $evaluation = app(GenerateTopicEvaluation::class)->handle($topic);
        $questionIds = $evaluation->questions()->pluck('questions.id')->all();
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->put("/admin/topics/{$topic->id}/evaluation", [
            'title' => $evaluation->title, 'status' => 'published', 'passing_score' => 60, 'regenerate' => true,
        ])->assertRedirect()
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'rate-limited'))
            ->assertSessionMissing('success');

        $this->assertSame($questionIds, $evaluation->fresh()->questions()->pluck('questions.id')->all());
        Http::assertSentCount(2);
    }

    public function test_draft_topic_questions_are_previewable_and_publishing_makes_the_evaluation_available(): void
    {
        config()->set('xplora.ai.pipeline', false);
        Http::fake(['ai.example.test/*' => Http::response($this->response($this->questions()))]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())
            ->put('/admin/topics/'.$this->makeTopic($term, $this->topicPayload($term->id, 'draft'))->id, $this->topicPayload($term->id, 'draft'))->assertRedirect();
        $topic = Topic::sole();
        $this->assertSame('draft', $topic->evaluations()->sole()->status->value);

        $this->patch("/admin/topics/{$topic->id}/status", ['status' => 'published'])->assertRedirect();

        $this->assertSame('published', $topic->evaluations()->sole()->status->value);
        $this->actingAs($this->unlockTermsFor(User::factory()->create()))
            ->get("/learn/{$term->slug}/{$topic->slug}/evaluation")->assertOk();
        Http::assertSentCount(2);
    }

    public function test_students_cannot_trigger_automatic_question_generation(): void
    {
        Http::fake();
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->create());

        $this->post('/admin/topics', $this->topicPayload($term->id))->assertForbidden();

        $this->assertDatabaseCount('topics', 0);
        $this->assertDatabaseCount('questions', 0);
        Http::assertNothingSent();
    }
}
