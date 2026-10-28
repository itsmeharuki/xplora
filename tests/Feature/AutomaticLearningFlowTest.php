<?php

namespace Tests\Feature;

use App\Actions\CalculateTermGrade;
use App\Actions\GenerateTermAssessment;
use App\Actions\RecordTopicProgress;
use App\Models\Assessment;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AutomaticLearningFlowTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function fakeGeneration(bool $fail = false): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test',
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 2]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => function ($request) use ($fail) {
            if ($fail) {
                return Http::response('unavailable', 503);
            }
            $system = $request['messages'][0]['content'];
            preg_match('/Generate exactly (\d+)/', $system, $match);
            $final = str_contains($system, 'FINAL EXAM');
            $game = str_contains($system, 'rounds that match');
            $items = array_map(fn (int $n): array => $game
                ? ['type' => 'arithmetic', 'prompt' => "Find {$n} + 5", 'answer' => $n + 5, 'options' => [$n + 3, $n + 4, $n + 5, $n + 6], 'explanation' => 'Add five.']
                : ['type' => 'numeric', 'prompt' => ($final ? "Solve 2x + {$n} = ".(10 + $n) : "Solve x + {$n} = ".(5 + $n)), 'answer' => '5', 'explanation' => 'Isolate x by undoing each operation.'], range(1, (int) $match[1]));

            return Http::response(['choices' => [['message' => ['content' => json_encode([$game ? 'rounds' : 'questions' => $items])]]]]);
        }]);
    }

    public function test_students_generate_games_and_quizzes_without_a_question_bank_and_cannot_see_answers(): void
    {
        $this->fakeGeneration();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term, ['title' => 'Linear equations']);
        $student = $this->unlockTermsFor(User::factory()->create());
        $base = "/learn/{$term->slug}/{$topic->slug}";

        $this->actingAs($student)->post($base.'/activity/generate')->assertRedirect()->assertSessionHas('success');
        $this->assertCount(10, $topic->publishedActivity()->rounds());
        $this->prepareQuizFor($student, $topic);
        $this->post($base.'/evaluation/generate')->assertRedirect($base.'/evaluation');
        $this->get($base.'/evaluation')->assertOk()->assertInertia(fn (Assert $page) => $page->has('questions', 2)->missing('questions.0.correct_answer'));
        $this->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page->has('activity.rounds', 10)->missing('activity.rounds.0.answer'));
        $this->post($base.'/activity/generate')->assertRedirect();
        $this->assertDatabaseCount('activities', 1);
        Http::assertSentCount(2);
    }

    public function test_generation_rejects_locked_terms_mismatched_topics_and_staff(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $other = $this->makeTopic($this->makeTerm());
        $student = User::factory()->create(['section' => null]);
        $this->actingAs($student)->post("/learn/{$term->slug}/{$topic->slug}/activity/generate")->assertForbidden();
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation/generate")->assertForbidden();
        $this->post("/learn/{$term->slug}/{$other->slug}/activity/generate")->assertNotFound();
        $this->actingAs(User::factory()->contentAdmin()->create())->post("/learn/{$term->slug}/{$topic->slug}/activity/generate")->assertForbidden();
        $this->assertDatabaseCount('activities', 0);
        Http::assertNothingSent();
    }

    public function test_final_exam_waits_for_every_approved_classmate_and_uses_separate_double_length_questions(): void
    {
        $this->fakeGeneration();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create(['section' => 'A', 'grade_level' => 'Grade 10']));
        $classmate = User::factory()->create(['section' => 'A', 'grade_level' => 'Grade 10']);
        User::factory()->create(['section' => 'B', 'grade_level' => 'Grade 10']);
        User::factory()->create(['section' => 'A', 'grade_level' => 'Grade 11']);
        User::factory()->create(['section' => 'A', 'grade_level' => 'Grade 10', 'approval_status' => 'pending']);
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->post("/learn/{$term->slug}/{$topic->slug}/evaluation/generate")->assertRedirect();
        $exam = app(GenerateTermAssessment::class)->handle($term);

        $this->get("/assessments/{$exam->id}")->assertForbidden();
        $this->post("/assessments/{$exam->id}", ['answers' => []])->assertForbidden();
        $this->post("/learn/{$term->slug}/final-exam/generate")->assertForbidden();
        $this->assertSame(['completed' => 1, 'total' => 2, 'ready' => false], $term->sectionCompletion($student));
        $this->completeTermFor($classmate, $term);
        $this->get("/assessments/{$exam->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->has('questions', 4)->missing('questions.0.correct_answer'));
        $this->assertSame(0, $exam->questions()->whereIn('questions.id', $topic->evaluations()->sole()->questions()->pluck('questions.id'))->count());
        Http::assertSent(fn ($request): bool => str_contains($request['messages'][0]['content'], 'FINAL EXAM') && str_contains($request['messages'][0]['content'], 'at least two reasoning steps'));
    }

    public function test_last_student_completion_automatically_prepares_the_final_exam(): void
    {
        $this->fakeGeneration();
        config()->set(['xplora.completion.require_evaluation' => false, 'xplora.completion.require_activity' => false]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create());

        app(RecordTopicProgress::class)->markLessonViewed($student, $topic);

        $this->assertSame(4, Assessment::sole()->questions()->count());
        Http::assertSentCount(1);
    }

    public function test_generation_failure_is_retryable_and_does_not_create_partial_content(): void
    {
        $this->fakeGeneration(fail: true);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);

        $this->actingAs($student)->post("/learn/{$term->slug}/final-exam/generate")->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('questions', 0);
        Http::assertSentCount(1);
    }

    public function test_a_ready_section_can_publish_an_already_generated_draft_without_regenerating_questions(): void
    {
        $this->fakeGeneration();
        $term = $this->makeTerm();
        $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);
        $exam = app(GenerateTermAssessment::class)->handle($term);
        $exam->update(['status' => 'draft']);

        $this->actingAs($student)->post("/learn/{$term->slug}/final-exam/generate")
            ->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($exam->fresh()->isPublished());
        $this->assertDatabaseCount('assessments', 1);
        Http::assertSentCount(1);
    }

    public function test_teacher_sees_computed_term_grade_using_latest_attempts_and_incomplete_terms_stay_pending(): void
    {
        config()->set('xplora.grading.quiz_weight', 50);
        $term = $this->makeTerm();
        $first = $this->makeTopic($term);
        $second = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create());
        foreach ([$first, $second] as $topic) {
            $evaluation = $this->makeEvaluation($topic);
            $evaluation->attempts()->create(['user_id' => $student->id, 'topic_id' => $topic->id, 'score' => 0, 'max_score' => 10, 'percentage' => 0, 'passed' => false, 'submitted_at' => now()->subMinute()]);
            $evaluation->attempts()->create(['user_id' => $student->id, 'topic_id' => $topic->id, 'score' => 8, 'max_score' => 10, 'percentage' => 80, 'passed' => true, 'submitted_at' => now()]);
        }
        $grades = app(CalculateTermGrade::class)->handle(collect([$student]));
        $this->assertNull($grades[$student->id][0]['grade']);
        $exam = $term->assessments()->create(['title' => 'Final exam', 'status' => 'published', 'passing_score' => 60]);
        $exam->attempts()->create(['user_id' => $student->id, 'term_id' => $term->id, 'score' => 6, 'max_score' => 10, 'percentage' => 60, 'passed' => true, 'submitted_at' => now()]);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacher->sections()->attach(Section::where('name', $student->section)->sole());

        $this->actingAs($teacher)->get('/teacher')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('students.0.term_grades.0.quiz_average', 80)
            ->where('students.0.term_grades.0.exam_score', 60)
            ->where('students.0.term_grades.0.grade', 70));
    }
}
