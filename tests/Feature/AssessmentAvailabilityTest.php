<?php

namespace Tests\Feature;

use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AssessmentAvailabilityTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_every_student_in_the_same_section_and_grade_must_finish_and_pending_document_categories_keep_the_exam_locked(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $assessment = $this->makeAssessment($term, [$this->makeNumericQuestion($topic, '3')]);
        $student = $this->unlockTermsFor(User::factory()->create(['grade_level' => 'Grade 10']));
        $classmate = User::factory()->create(['section' => $student->section, 'grade_level' => $student->grade_level]);
        User::factory()->create(['section' => $student->section, 'grade_level' => 'Grade 11']);
        User::factory()->create(['section' => 'Another section', 'grade_level' => $student->grade_level]);
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->get('/assessments/'.$assessment->id)->assertForbidden();
        $this->assertSame(['completed' => 1, 'total' => 2, 'ready' => false], $term->sectionCompletion($student));
        $this->completeTermFor($classmate, $term->fresh());
        $this->get('/assessments/'.$assessment->id)->assertOk();

        $this->makeTopic($term, ['status' => 'draft', 'document' => ['status' => 'queued']]);
        $this->get('/assessments/'.$assessment->id)->assertForbidden();
        $this->assertSame('Your administrator must finish preparing and publishing all document categories in this term.', $assessment->lockReason($student));
    }

    public function test_assessment_stays_locked_until_every_published_topic_is_completed(): void
    {
        $term = $this->makeTerm();
        $first = $this->makeTopic($term);
        $second = $this->makeTopic($term);
        $this->makeTopic($term, ['status' => 'draft']);
        $question = $this->makeNumericQuestion($first, '3');
        $assessment = $this->makeAssessment($term, [$question]);
        $student = $this->unlockTermsFor(User::factory()->create());
        TopicProgress::create(['user_id' => $student->id, 'topic_id' => $first->id, 'completed_at' => now()]);
        $progress = TopicProgress::create(['user_id' => $student->id, 'topic_id' => $second->id, 'lesson_viewed_at' => now()]);

        $this->actingAs($student)->get("/assessments/{$assessment->id}")->assertForbidden();
        $this->post("/assessments/{$assessment->id}", ['answers' => [$question->id => '3']])->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('assessments.0.lock_reason', 'Complete all topics in this term to unlock the assessment.'));
        $this->get("/learn/{$term->slug}?search={$first->title}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('assessment.lock_reason', 'Complete all topics in this term to unlock the assessment.'));
        $this->assertDatabaseCount('assessment_attempts', 0);

        $progress->update(['completed_at' => now()]);
        $this->get("/assessments/{$assessment->id}")->assertOk()->assertDontSee('correct_answer', false);
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessments.0.lock_reason', null));
        $this->post("/assessments/{$assessment->id}", ['answers' => [$question->id => '3']])->assertRedirect();
        $this->assertDatabaseHas('assessment_attempts', ['user_id' => $student->id, 'assessment_id' => $assessment->id, 'percentage' => 100]);
    }

    public function test_another_students_completion_does_not_unlock_the_assessment(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $assessment = $this->makeAssessment($term, [$this->makeNumericQuestion($topic, '3')]);
        $owner = $this->unlockTermsFor(User::factory()->create());
        $other = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($owner, $term);

        $this->actingAs($other)->get("/assessments/{$assessment->id}")->assertForbidden();
        $this->actingAs($owner)->get("/assessments/{$assessment->id}")->assertOk();
    }

    public function test_empty_terms_and_assessments_without_questions_remain_locked(): void
    {
        $term = $this->makeTerm();
        $assessment = $this->makeAssessment($term, []);
        $student = $this->unlockTermsFor(User::factory()->create());

        $this->actingAs($student)->get("/assessments/{$assessment->id}")->assertForbidden();
        $this->makeTopic($term);
        $this->completeTermFor($student, $term->fresh());
        $this->get("/assessments/{$assessment->id}")->assertForbidden();
    }

    public function test_new_published_topics_lock_an_assessment_again_and_retry_rules_still_apply(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $question = $this->makeNumericQuestion($topic, '3');
        $assessment = $this->makeAssessment($term, [$question]);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->post("/assessments/{$assessment->id}", ['answers' => [$question->id => '3']])->assertRedirect();
        config()->set('xplora.assessment.allow_retries', false);
        $this->get("/assessments/{$assessment->id}")->assertForbidden();
        config()->set('xplora.assessment.allow_retries', true);
        $this->get("/assessments/{$assessment->id}")->assertOk();

        $this->makeTopic($term);
        $this->get("/assessments/{$assessment->id}")->assertForbidden();
    }
}
