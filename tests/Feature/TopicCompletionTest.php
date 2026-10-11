<?php

namespace Tests\Feature;

use App\Models\TopicProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TopicCompletionTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_topic_is_not_complete_until_lesson_and_evaluation_are_done(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        // Started only.
        $this->post("/learn/{$term->slug}/{$topic->slug}/start")->assertRedirect();
        $progress = TopicProgress::where('user_id', $student->id)->first();
        $this->assertNotNull($progress->started_at);
        $this->assertNull($progress->completed_at);

        // Evaluation only (no lesson read yet).
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
            'answers' => [(string) $question->id => '3'],
        ])->assertRedirect();

        $progress->refresh();
        $this->assertNotNull($progress->evaluation_completed_at);
        $this->assertNull($progress->completed_at);

        // Lesson read completes the topic.
        $this->post("/learn/{$term->slug}/{$topic->slug}/lesson-viewed")->assertRedirect();

        $progress->refresh();
        $this->assertNotNull($progress->lesson_viewed_at);
        $this->assertNotNull($progress->completed_at);
    }

    public function test_published_activity_must_be_completed_before_the_topic_finishes(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);
        $this->makeActivity($topic);

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->post("/learn/{$term->slug}/{$topic->slug}/lesson-viewed")->assertRedirect();
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
            'answers' => [(string) $question->id => '3'],
        ])->assertRedirect();

        $progress = TopicProgress::where('user_id', $student->id)->first();
        $this->assertNull($progress->completed_at, 'Activity is still required');

        // Submit the mini-game with all answers correct.
        $this->postJson("/learn/{$term->slug}/{$topic->slug}/activity", [
            'answers' => ['0' => 4, '1' => 5, '2' => 6, '3' => 5, '4' => 5],
        ])->assertOk()->assertJsonPath('result.percentage', 100)->assertJsonPath('topic_completed', true);

        $progress->refresh();
        $this->assertNotNull($progress->activity_completed_at);
        $this->assertNotNull($progress->completed_at);
        $this->assertSame(100, $progress->activity_best_score);
    }

    public function test_activity_score_below_the_passing_percentage_does_not_complete_the_topic(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);
        $this->makeActivity($topic);

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->post("/learn/{$term->slug}/{$topic->slug}/lesson-viewed")->assertRedirect();
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
            'answers' => [(string) $question->id => '3'],
        ])->assertRedirect();

        // Wrong answers only (0%).
        $this->postJson("/learn/{$term->slug}/{$topic->slug}/activity", [
            'answers' => ['0' => 99, '1' => 99, '2' => 99, '3' => 99, '4' => 99],
        ])->assertOk()->assertJsonPath('result.completed', false)->assertJsonPath('topic_completed', false);

        $progress = TopicProgress::where('user_id', $student->id)->first();
        $this->assertNull($progress->activity_completed_at);
        $this->assertNull($progress->completed_at);
        $this->assertSame(0, $progress->activity_best_score);
    }

    public function test_draft_content_is_not_visible_to_students(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['status' => 'draft']);

        $student = $this->makeStudent();
        $this->actingAs($student);

        $this->get("/learn/{$term->slug}/{$topic->slug}")->assertForbidden();
    }
}
