<?php

namespace Tests\Feature;

use App\Models\TopicProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class EvaluationSubmissionTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function setupTopic(): array
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic, ['passing_score' => 60]);

        $numeric = $this->makeNumericQuestion($topic, '3');
        $choice = $this->makeChoiceQuestion($topic, [
            ['label' => 'a', 'value' => 'a', 'correct' => false],
            ['label' => 'b', 'value' => 'b', 'correct' => true],
        ]);

        $this->attachQuestion($evaluation, $numeric, 0);
        $this->attachQuestion($evaluation, $choice, 1);

        $correctChoiceId = $choice->choices()->where('is_correct', true)->value('id');

        return [
            'term' => $term,
            'topic' => $topic,
            'evaluation' => $evaluation,
            'numeric_id' => $numeric->id,
            'choice_id' => $choice->id,
            'correct_choice_id' => $correctChoiceId,
        ];
    }

    private function submit(array $setup, array $answers, array $extra = [])
    {
        $topic = $setup['topic'];
        $this->prepareQuizFor(auth()->user(), $topic);

        return $this->post("/learn/{$topic->term->slug}/{$topic->slug}/evaluation", [
            'answers' => $answers,
            ...$extra,
        ]);
    }

    public function test_score_is_calculated_on_the_server_and_client_score_is_ignored(): void
    {
        $setup = $this->setupTopic();
        $topic = $setup['topic'];
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        // One correct answer, one wrong — client claims 100% and "passed".
        $this->submit($setup, [
            (string) $setup['numeric_id'] => '3',
            (string) $setup['choice_id'] => '99999',
        ], ['score' => 100, 'passed' => true])->assertRedirect();

        $attempt = $student->evaluationAttempts()->first();

        $this->assertNotNull($attempt);
        $this->assertSame(50, $attempt->percentage);
        $this->assertFalse($attempt->passed);
        $this->assertSame(1, $attempt->score);
        $this->assertSame(2, $attempt->max_score);
    }

    public function test_question_ids_outside_the_evaluation_are_never_scored(): void
    {
        $setup = $this->setupTopic();
        $topic = $setup['topic'];
        $otherTopic = $this->makeTopic($topic->term, ['title' => 'Other topic']);
        $foreignQuestion = $this->makeNumericQuestion($otherTopic, '42');

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->submit($setup, [
            (string) $setup['numeric_id'] => '3',
            (string) $setup['choice_id'] => (string) $setup['correct_choice_id'],
            (string) $foreignQuestion->id => '42',
        ])->assertRedirect();

        $attempt = $student->evaluationAttempts()->first();

        // Foreign question is ignored entirely: max score stays at 2.
        $this->assertSame(2, $attempt->max_score);
        $this->assertSame(2, $attempt->score);
        $this->assertSame(100, $attempt->percentage);
        $this->assertSame(2, $attempt->answers()->count());
    }

    public function test_duplicate_submission_with_same_client_token_is_idempotent(): void
    {
        $setup = $this->setupTopic();
        $topic = $setup['topic'];
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $payload = [
            'answers' => [
                (string) $setup['numeric_id'] => '3',
                (string) $setup['choice_id'] => (string) $setup['correct_choice_id'],
            ],
            'client_token' => '22222222-2222-4222-8222-222222222222',
        ];

        $this->submit($setup, $payload['answers'], ['client_token' => $payload['client_token']])->assertRedirect();
        $this->submit($setup, $payload['answers'], ['client_token' => $payload['client_token']])->assertRedirect();

        $this->assertSame(1, $student->evaluationAttempts()->count());
        $this->assertSame(1, $student->topicProgress()->first()->attempts_count);
    }

    public function test_submission_records_answers_and_updates_progress(): void
    {
        $setup = $this->setupTopic();
        $topic = $setup['topic'];
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->submit($setup, [
            (string) $setup['numeric_id'] => '3',
            (string) $setup['choice_id'] => (string) $setup['correct_choice_id'],
        ])->assertRedirect();

        $progress = TopicProgress::where('user_id', $student->id)->where('topic_id', $topic->id)->first();

        $this->assertNotNull($progress);
        $this->assertNotNull($progress->evaluation_completed_at);
        $this->assertSame(100, $progress->best_score);
        $this->assertSame(1, $progress->attempts_count);

        $attempt = $student->evaluationAttempts()->first();
        $this->assertSame('3', (string) $attempt->answers()->first()->answer);
        $this->assertNotNull($attempt->answers()->first()->question_prompt);
    }

    public function test_answers_are_not_graded_without_an_answer(): void
    {
        $setup = $this->setupTopic();
        $topic = $setup['topic'];
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->submit($setup, [
            (string) $setup['numeric_id'] => null,
            (string) $setup['choice_id'] => null,
        ])->assertRedirect();

        $attempt = $student->evaluationAttempts()->first();

        $this->assertSame(0, $attempt->score);
        $this->assertFalse($attempt->passed);
        $this->assertSame(2, $attempt->answers()->where('is_correct', false)->count());
    }
}
