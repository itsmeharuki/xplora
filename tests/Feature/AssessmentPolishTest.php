<?php

namespace Tests\Feature;

use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Enums\Role;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AssessmentPolishTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_saving_a_passing_score_preserves_the_preview_and_student_question_order(): void
    {
        Http::preventStrayRequests();
        $topic = $this->makeTopic($this->makeTerm());
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic, ['source_hash' => GenerateTopicEvaluation::sourceHash($topic)]);
        $last = $this->makeNumericQuestion($topic, '7', ['prompt' => 'Calculate 3 + 4.']);
        $first = $this->makeNumericQuestion($topic, '3', ['prompt' => 'Solve 2x + 4 = 10.']);
        $this->attachQuestion($evaluation, $last, 1);
        $this->attachQuestion($evaluation, $first, 0);
        $admin = User::factory()->contentAdmin()->create();

        $this->actingAs($admin)->put('/admin/topics/'.$topic->id.'/evaluation', [
            'title' => $evaluation->title, 'status' => 'published', 'passing_score' => 85,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(85, $evaluation->fresh()->passing_score);
        $this->assertSame([$first->id, $last->id], $evaluation->questions()->pluck('questions.id')->all());
        $this->get('/admin/topics/'.$topic->id.'/edit')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.id', $first->id)->where('questions.1.id', $last->id)->where('evaluation.passing_score', 85));
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->prepareQuizFor($student, $topic);
        $this->actingAs($student)->get('/learn/'.$topic->term->slug.'/'.$topic->slug.'/evaluation')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('questions', 2)->where('questions.0.id', $first->id)->where('questions.1.id', $last->id)
            ->where('evaluation.passing_score', 85)->missing('questions.0.correct_answer')->missing('questions.0.explanation'));
        $this->post('/learn/'.$topic->term->slug.'/'.$topic->slug.'/evaluation', ['answers' => [$first->id => '3', $last->id => '0']])->assertRedirect();
        $this->assertFalse($student->evaluationAttempts()->sole()->passed);
        Http::assertNothingSent();
    }

    public function test_final_exam_settings_preserve_saved_questions_and_are_used_for_grading(): void
    {
        Http::preventStrayRequests();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $first = $this->makeNumericQuestion($topic, '3');
        $second = $this->makeNumericQuestion($topic, '5');
        $exam = $this->makeAssessment($term, [$second, $first], ['source_hash' => GenerateTermAssessment::sourceHash($term)]);
        $this->put($this->teacherExamUrl($term), ['passing_score' => 50])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->get('/teacher')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('final_exams.0.exam.passing_score', 50)->where('final_exams.0.exam.questions_count', 2));
        $this->assertSame([$second->id, $first->id], $exam->questions()->pluck('questions.id')->all());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);
        $this->actingAs($student)->get('/assessments/'.$exam->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('assessment.passing_score', 50)->where('questions.0.id', $second->id)->where('questions.1.id', $first->id)
            ->missing('questions.0.correct_answer'));
        $this->post('/assessments/'.$exam->id, ['answers' => [$second->id => '0', $first->id => '3']])->assertRedirect();
        $this->assertTrue($student->assessmentAttempts()->sole()->passed);
        Http::assertNothingSent();
    }

    #[TestWith([-1])]
    #[TestWith([101])]
    #[TestWith([60.5])]
    #[TestWith([''])]
    public function test_invalid_passing_scores_are_rejected_without_changing_settings(mixed $score): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $quiz = $this->makeEvaluation($topic, ['passing_score' => 80]);
        $exam = $this->makeAssessment($topic->term, [], ['passing_score' => 80]);
        $this->actingAs(User::factory()->contentAdmin()->create());

        $this->put('/admin/topics/'.$topic->id.'/evaluation', ['title' => $quiz->title, 'status' => 'published', 'passing_score' => $score])
            ->assertSessionHasErrors('passing_score');
        $this->put($this->teacherExamUrl($topic->term), ['passing_score' => $score])->assertSessionHasErrors('passing_score');

        $this->assertSame(80, $quiz->fresh()->passing_score);
        $this->assertSame(80, $exam->fresh()->passing_score);
    }

    public function test_students_cannot_change_passing_scores(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $quiz = $this->makeEvaluation($topic, ['passing_score' => 80]);
        $exam = $this->makeAssessment($topic->term, [], ['passing_score' => 80]);
        $this->actingAs(User::factory()->create());

        $this->put('/admin/topics/'.$topic->id.'/evaluation', ['title' => $quiz->title, 'status' => 'published', 'passing_score' => 0])->assertForbidden();
        $url = $this->teacherExamUrl($topic->term);
        $this->actingAs(User::where('role', Role::Student)->first())->put($url, ['passing_score' => 0])->assertForbidden();

        $this->assertSame(80, $quiz->fresh()->passing_score);
        $this->assertSame(80, $exam->fresh()->passing_score);
    }

    public function test_regeneration_preserves_admin_thresholds(): void
    {
        config()->set('xplora.documents.use_ai', false);
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready']]);
        $this->makePublishedLesson($topic);
        $quiz = $this->makeEvaluation($topic, ['passing_score' => 92]);
        $exam = $this->makeAssessment($topic->term, [], ['passing_score' => 88]);

        app(GenerateTopicEvaluation::class)->handle($topic, force: true);
        app(GenerateTermAssessment::class)->handle($topic->term, $exam, force: true);

        $this->assertSame(92, $quiz->fresh()->passing_score);
        $this->assertSame(88, $exam->fresh()->passing_score);
        $this->assertGreaterThan(0, $quiz->questions()->count());
        $this->assertGreaterThan(0, $exam->questions()->count());
    }

    private function teacherExamUrl(Term $term): string
    {
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $section = Section::firstOrCreate(['name' => 'Exam settings'], ['grade_level' => 'Grade 10']);
        $teacher->sections()->attach($section);
        $section->unlockedTerms()->syncWithoutDetaching([$term->id]);
        $this->actingAs($teacher);

        return "/teacher/sections/{$section->id}/terms/{$term->id}/final-exam";
    }
}
