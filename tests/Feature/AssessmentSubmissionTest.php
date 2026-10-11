<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AssessmentSubmissionTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function setupAssessment(): array
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $numeric = $this->makeNumericQuestion($topic, '3');
        $trueFalse = $this->makeTrueFalseQuestion($topic, 'true');
        $assessment = $this->makeAssessment($topic->term, [$numeric, $trueFalse]);

        return [
            'term' => $term,
            'topic' => $topic,
            'assessment' => $assessment,
            'numeric_id' => $numeric->id,
            'true_false_id' => $trueFalse->id,
        ];
    }

    public function test_assessment_submission_persists_attempt_and_answers(): void
    {
        $setup = $this->setupAssessment();
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));
        $this->completeTermFor($student, $setup['term']);

        $this->post("/assessments/{$setup['assessment']->id}", [
            'answers' => [
                (string) $setup['numeric_id'] => '3',
                (string) $setup['true_false_id'] => 'false',
            ],
        ])->assertRedirect();

        $attempt = $student->assessmentAttempts()->first();

        $this->assertNotNull($attempt);
        $this->assertSame(1, $attempt->score);
        $this->assertSame(2, $attempt->max_score);
        $this->assertSame(50, $attempt->percentage);
        $this->assertFalse($attempt->passed);
        $this->assertSame(2, $attempt->answers()->count());
        $this->assertNotNull($attempt->submitted_at);
    }

    public function test_assessment_result_is_idempotent_for_retries(): void
    {
        $setup = $this->setupAssessment();
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));
        $this->completeTermFor($student, $setup['term']);

        $answers = [
            (string) $setup['numeric_id'] => '3',
            (string) $setup['true_false_id'] => 'true',
        ];
        $token = '33333333-3333-4333-8333-333333333333';

        $this->post("/assessments/{$setup['assessment']->id}", ['answers' => $answers, 'client_token' => $token]);
        $this->post("/assessments/{$setup['assessment']->id}", ['answers' => $answers, 'client_token' => $token]);

        $this->assertSame(1, $student->assessmentAttempts()->count());
        $this->assertSame(100, $student->assessmentAttempts()->first()->percentage);
    }

    public function test_draft_assessment_is_not_attemptable(): void
    {
        $setup = $this->setupAssessment();
        $setup['assessment']->update(['status' => 'draft']);

        $student = $this->makeStudent();
        $this->actingAs($student);

        $this->get("/assessments/{$setup['assessment']->id}")->assertForbidden();
    }

    public function test_another_student_cannot_review_someone_elses_attempt(): void
    {
        $setup = $this->setupAssessment();
        $owner = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($owner));
        $this->completeTermFor($owner, $setup['term']);

        $this->post("/assessments/{$setup['assessment']->id}", [
            'answers' => [
                (string) $setup['numeric_id'] => '3',
                (string) $setup['true_false_id'] => 'true',
            ],
        ])->assertRedirect();

        $attempt = $owner->assessmentAttempts()->first();
        $this->get("/results/assessments/{$attempt->id}")->assertOk();

        $other = $this->makeStudent();
        $this->actingAs($other);
        $this->get("/results/assessments/{$attempt->id}")->assertForbidden();
    }
}
