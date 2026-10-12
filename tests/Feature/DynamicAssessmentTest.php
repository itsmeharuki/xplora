<?php

namespace Tests\Feature;

use App\Actions\GenerateTermAssessment;
use App\Models\Assessment;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class DynamicAssessmentTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function configureAi(): void
    {
        config()->set([
            'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test-key',
            'xplora.ai.base_url' => 'https://ai.example.test/v1',
            'xplora.evaluation.questions_per_topic' => 1,
        ]);
        Http::preventStrayRequests();
    }

    private function aiQuestions(array $questions): array
    {
        $expanded = [];
        foreach ($questions as $question) {
            $expanded[] = $question;
        }
        foreach ($questions as $question) {
            $expanded[] = [...$question, 'prompt' => 'Apply the same principle in a second scenario: '.$question['prompt']];
        }

        return ['choices' => [['message' => ['content' => json_encode(['questions' => $expanded])]]]];
    }

    private function saveLesson(Topic $topic, string $body): void
    {
        $this->put("/admin/topics/{$topic->id}/lesson", [
            'title' => $topic->title.' lesson', 'status' => 'published', 'auto_video' => false,
            'sections' => [['title' => 'Concept', 'body' => $body]],
        ])->assertRedirect();
    }

    public function test_retry_keeps_validated_topic_work_without_publishing_a_partial_exam(): void
    {
        $this->configureAi();
        $term = $this->makeTerm();
        $this->makeTopic($term, ['title' => 'Linear equations']);
        $this->makeTopic($term, ['title' => 'Quadratic equations']);
        Http::fake(['ai.example.test/v1/chat/completions' => Http::sequence()
            ->push($this->aiQuestions([['type' => 'numeric', 'prompt' => 'Solve 2x + 4 = 10.', 'answer' => '3', 'explanation' => 'Subtract four, then divide by two.']]))
            ->push([], 503)
            ->push($this->aiQuestions([['type' => 'numeric', 'prompt' => 'Find the positive root of x squared = 9.', 'answer' => '3', 'explanation' => 'Take the positive square root.']]))]);

        $this->assertNull(app(GenerateTermAssessment::class)->handle($term));
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('questions', 0);

        $assessment = app(GenerateTermAssessment::class)->handle($term);

        $this->assertSame(4, $assessment?->questions()->count());
        Http::assertSentCount(3);
    }

    public function test_saving_a_lesson_automatically_generates_questions_from_its_actual_content(): void
    {
        $this->configureAi();
        Http::fake(['ai.example.test/v1/chat/completions' => Http::response($this->aiQuestions([
            ['type' => 'numeric', 'prompt' => 'Solve x + 5 = 9.', 'answer' => '4', 'explanation' => 'Subtract 5 from 9.'],
        ]))]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->saveLesson($topic, 'To solve x + 5 = 9, subtract 5 from both sides. x = 4.');

        $assessment = Assessment::sole();
        $this->assertSame('ai', $assessment->generator);
        $this->assertTrue($assessment->isPublished());
        $this->assertSame('Solve x + 5 = 9.', $assessment->questions()->firstOrFail()->prompt);
        $this->assertSame(0, $topic->questions()->count());
        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'lesson-based assessment')
            && str_contains($request['messages'][1]['content'], 'subtract 5 from both sides'));
        $this->saveLesson($topic, 'To solve x + 5 = 9, subtract 5 from both sides. x = 4.');
        $this->assertDatabaseCount('assessments', 1);
        $this->assertDatabaseCount('questions', 2);
    }

    public function test_changed_lessons_regenerate_questions_preserve_results_and_reject_old_form_answers(): void
    {
        $this->configureAi();
        Http::fake(['ai.example.test/v1/chat/completions' => fn ($request) => Http::response($this->aiQuestions([
            str_contains($request['messages'][1]['content'], 'x + 2 = 8')
                ? ['type' => 'numeric', 'prompt' => 'Solve x + 2 = 8.', 'answer' => '6', 'explanation' => 'Subtract 2.']
                : ['type' => 'numeric', 'prompt' => 'Solve x + 5 = 9.', 'answer' => '4', 'explanation' => 'Subtract 5.'],
        ]))]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin);
        $this->saveLesson($topic, 'x + 5 = 9, so x = 4.');
        $assessment = Assessment::sole();
        $oldQuestion = $assessment->questions()->firstOrFail();
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->post("/assessments/{$assessment->id}", ['answers' => $assessment->questions()->get()->mapWithKeys(fn ($question) => [$question->id => '4'])->all()])->assertRedirect();
        $attempt = $student->assessmentAttempts()->sole();

        $this->actingAs($admin);
        $this->saveLesson($topic, 'x + 2 = 8, so x = 6.');

        $this->assertSame('Solve x + 2 = 8.', $assessment->questions()->firstOrFail()->prompt);
        $this->assertModelExists($oldQuestion);
        $this->assertSame('Solve x + 5 = 9.', $attempt->answers()->where('question_id', $oldQuestion->id)->sole()->question_prompt);
        $this->actingAs($student)->get("/results/assessments/{$attempt->id}")->assertOk();
        $this->post("/assessments/{$assessment->id}", ['answers' => [$oldQuestion->id => '4']])->assertSessionHasErrors('answers');
        $this->assertDatabaseCount('assessment_attempts', 1);
    }

    public function test_invalid_ai_choices_do_not_publish_an_invalid_assessment_or_undo_a_lesson_save(): void
    {
        $this->configureAi();
        Http::fake(['ai.example.test/v1/chat/completions' => Http::response($this->aiQuestions([
            ['type' => 'multiple_choice', 'prompt' => 'Pick 4.', 'answer' => 8, 'choices' => ['1', '2', '3', '4'], 'explanation' => 'Choose 4.'],
        ]))]);
        $topic = $this->makeTopic($this->makeTerm());
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->saveLesson($topic, 'x + 5 = 9, so x = 4.');

        $this->assertSame('x + 5 = 9, so x = 4.', $topic->lesson()->sole()->sections()->sole()->body);
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_generation_failure_keeps_old_results_but_locks_outdated_assessment_questions(): void
    {
        $this->configureAi();
        Http::fake(['ai.example.test/v1/chat/completions' => fn ($request) => str_contains($request['messages'][1]['content'], 'lesson now covers')
            ? Http::response('unavailable', 503)
            : Http::response($this->aiQuestions([
                ['type' => 'numeric', 'prompt' => 'Solve x + 5 = 9.', 'answer' => '4', 'explanation' => 'Subtract 5.'],
            ]))]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs(User::factory()->contentAdmin()->create());
        $this->saveLesson($topic, 'x + 5 = 9, so x = 4.');
        $assessment = Assessment::sole();
        $oldQuestion = $assessment->questions()->firstOrFail();

        $this->saveLesson($topic, 'The lesson now covers x + 2 = 8, so x = 6.');

        $this->assertSame($oldQuestion->id, $assessment->questions()->firstOrFail()->id);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->get("/assessments/{$assessment->id}")->assertForbidden();
    }

    public function test_without_ai_final_exams_do_not_reuse_easier_quiz_questions(): void
    {
        config()->set('xplora.ai.enabled', false);
        Http::preventStrayRequests();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $question = $this->makeNumericQuestion($topic, '3');

        $assessment = app(GenerateTermAssessment::class)->handle($term);

        $this->assertNull($assessment);
        $this->assertModelExists($question);
        $emptyTerm = $this->makeTerm();
        $this->makeTopic($emptyTerm);
        $this->assertNull(app(GenerateTermAssessment::class)->handle($emptyTerm));
        Http::assertNothingSent();
    }

    public function test_all_supported_ai_question_types_are_stored_and_graded_on_the_server(): void
    {
        $this->configureAi();
        config()->set('xplora.evaluation.questions_per_topic', 3);
        Http::fake(['ai.example.test/v1/chat/completions' => Http::response($this->aiQuestions([
            ['type' => 'numeric', 'prompt' => 'Solve x + 5 = 9.', 'answer' => '4', 'explanation' => 'Subtract 5.'],
            ['type' => 'true_false', 'prompt' => 'x is 4.', 'answer' => 'true', 'explanation' => '4 + 5 = 9.'],
            ['type' => 'multiple_choice', 'prompt' => 'Which value solves the equation?', 'answer' => 2, 'choices' => ['2', '3', '4', '5'], 'explanation' => '4 + 5 = 9.'],
        ]))]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->actingAs(User::factory()->contentAdmin()->create());
        $this->saveLesson($topic, 'To solve x + 5 = 9, subtract 5. x = 4.');
        $assessment = Assessment::sole();
        $questions = $assessment->questions()->get();
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);

        $this->actingAs($student)->post("/assessments/{$assessment->id}", ['answers' => [
            $questions[0]->id => '4', $questions[1]->id => 'true',
            $questions[2]->id => (string) $questions[2]->choices()->where('is_correct', true)->sole()->id,
            $questions[3]->id => '4', $questions[4]->id => 'true',
            $questions[5]->id => (string) $questions[5]->choices()->where('is_correct', true)->sole()->id,
        ]])->assertRedirect();

        $this->assertDatabaseHas('assessment_attempts', ['assessment_id' => $assessment->id, 'user_id' => $student->id, 'percentage' => 100]);
        $this->assertSame(0, $topic->questions()->count());
    }

    public function test_a_term_exam_generates_forty_related_questions_for_each_topic_without_lessons(): void
    {
        $this->configureAi();
        config()->set('xplora.evaluation.questions_per_topic', 20);
        Http::fake(['ai.example.test/*' => function ($request) {
            $title = str_contains($request['messages'][1]['content'], 'Linear equations') ? 'Linear equations' : 'Fractions';

            return Http::response($this->aiQuestions(array_map(fn (int $number): array => [
                'type' => 'numeric', 'prompt' => $title.': practice problem '.$number,
                'answer' => '5', 'explanation' => 'The computed result is 5.',
            ], range(1, 20))));
        }]);
        $term = $this->makeTerm();
        $first = $this->makeTopic($term, ['title' => 'Linear equations']);
        $second = $this->makeTopic($term, ['title' => 'Fractions']);
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->post("/admin/terms/{$term->id}/assessments", ['title' => 'Full topic assessment', 'passing_score' => 60])
            ->assertRedirect()->assertSessionHasNoErrors();

        $assessment = Assessment::sole();
        $this->assertSame(80, $assessment->questions()->count());
        $this->assertSame(40, $assessment->questions()->where('questions.topic_id', $first->id)->count());
        $this->assertSame(40, $assessment->questions()->where('questions.topic_id', $second->id)->count());
        $this->assertNull($first->lesson()->first());
        $this->assertNull($second->lesson()->first());
        Http::assertSentCount(2);
    }
}
