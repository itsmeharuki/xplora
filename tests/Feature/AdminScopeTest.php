<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

/**
 * Administrators author and check content; students take it. These tests pin
 * down that split so it cannot silently regress.
 */
class AdminScopeTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function buildQuiz(): array
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);

        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);

        $assessment = $this->makeAssessment($term, [$question]);

        return compact('term', 'topic', 'evaluation', 'question', 'assessment');
    }

    private function makeAdmin(): User
    {
        $admin = $this->makeStudent(['username' => 'editor']);
        $admin->update(['role' => Role::ContentAdmin]);

        return $admin;
    }

    public function test_administrators_cannot_take_evaluations(): void
    {
        $quiz = $this->buildQuiz();
        $this->actingAs($this->makeAdmin());

        $url = "/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/evaluation";

        $this->get($url)->assertForbidden();
        $this->post($url, ['answers' => [(string) $quiz['question']->id => '3']])->assertForbidden();

        $this->assertDatabaseCount('evaluation_attempts', 0);
    }

    public function test_administrators_cannot_take_assessments(): void
    {
        $quiz = $this->buildQuiz();
        $this->actingAs($this->makeAdmin());

        $this->get("/assessments/{$quiz['assessment']->id}")->assertForbidden();
        $this->post("/assessments/{$quiz['assessment']->id}", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertForbidden();

        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_administrators_cannot_submit_the_mini_game(): void
    {
        $quiz = $this->buildQuiz();
        $this->makeActivity($quiz['topic']);

        $this->actingAs($this->makeAdmin());

        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/activity", [
            'answers' => ['0' => 4],
        ])->assertForbidden();
    }

    public function test_administrators_can_still_read_the_material(): void
    {
        $quiz = $this->buildQuiz();
        $this->actingAs($this->makeAdmin());

        $this->get("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}")->assertOk();
    }

    public function test_students_can_still_take_their_quizzes(): void
    {
        $quiz = $this->buildQuiz();
        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));
        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/lesson-viewed")->assertRedirect();

        $this->get("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/evaluation")->assertOk();
        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/evaluation", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertRedirect();

        $this->get("/assessments/{$quiz['assessment']->id}")->assertOk();
        $this->post("/assessments/{$quiz['assessment']->id}", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertRedirect();

        $this->assertDatabaseCount('evaluation_attempts', 1);
        $this->assertDatabaseCount('assessment_attempts', 1);
    }

    public function test_content_administrators_can_check_student_submissions(): void
    {
        $quiz = $this->buildQuiz();
        $student = $this->makeStudent();

        $this->actingAs($this->unlockTermsFor($student));
        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/lesson-viewed")->assertRedirect();
        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/evaluation", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertRedirect();
        $this->post("/assessments/{$quiz['assessment']->id}", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertRedirect();

        $evaluationAttempt = $student->evaluationAttempts()->firstOrFail();
        $assessmentAttempt = $student->assessmentAttempts()->firstOrFail();

        $this->actingAs($this->makeAdmin());

        $this->get("/results/evaluations/{$evaluationAttempt->id}")->assertOk();
        $this->get("/results/assessments/{$assessmentAttempt->id}")->assertOk();
    }

    public function test_the_progress_overview_requires_content_permission(): void
    {
        $quiz = $this->buildQuiz();
        $student = $this->makeStudent();

        $this->actingAs($student);
        $this->get('/admin/students')->assertForbidden();

        $this->actingAs($this->makeAdmin());
        $this->get('/admin/students')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Students')
                ->has('students')
                ->where('topics_total', 1));
    }

    public function test_the_progress_detail_only_accepts_student_accounts(): void
    {
        $quiz = $this->buildQuiz();
        $student = $this->makeStudent();
        $admin = $this->makeAdmin();

        $this->actingAs($student);
        $this->get("/admin/students/{$student->id}")->assertForbidden();

        $this->actingAs($admin);
        $this->get("/admin/students/{$student->id}")->assertOk();
        $this->get("/admin/students/{$admin->id}")->assertNotFound();
    }

    public function test_the_progress_detail_lists_submissions_for_checking(): void
    {
        $quiz = $this->buildQuiz();
        $student = $this->makeStudent();
        $this->prepareQuizFor($student, $quiz['topic']);

        $this->actingAs($this->unlockTermsFor($student));
        $this->post("/learn/{$quiz['term']->slug}/{$quiz['topic']->slug}/evaluation", [
            'answers' => [(string) $quiz['question']->id => '3'],
        ])->assertRedirect();

        $attempt = $student->evaluationAttempts()->firstOrFail();

        $this->actingAs($this->makeAdmin());
        $this->get("/admin/students/{$student->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/StudentProgress')
                ->where('student.username', $student->username)
                ->has('evaluationAttempts', 1)
                ->where('evaluationAttempts.0.url', "/results/evaluations/{$attempt->id}"));
    }

    public function test_the_learning_dashboard_is_students_only(): void
    {
        // Administrators administer: /dashboard bounces them to /admin so
        // they never see the student task/minigame dashboard.
        $this->actingAs($this->makeAdmin());

        $this->get('/dashboard')->assertRedirect('/admin');

        $this->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.can_take_quizzes', false));

        $this->actingAs($this->makeStudent());

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.can_take_quizzes', true));
    }

    public function test_logging_in_lands_each_role_on_its_own_home(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);

        User::create([
            'username' => 'root',
            'password' => bcrypt('password'),
            'role' => Role::SystemAdmin,
        ]);
        User::create([
            'username' => 'faculty',
            'password' => bcrypt('password'),
            'role' => Role::Teacher,
        ]);
        User::create([
            'username' => 'pupil',
            'password' => bcrypt('password'),
            'role' => Role::Student,
            'grade_level' => $section->grade_level,
            'section' => $section->name,
        ]);

        $this->post('/login', ['username' => 'root', 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->post('/logout');

        $this->post('/login', ['username' => 'faculty', 'password' => 'password'])
            ->assertRedirect('/teacher');
        $this->post('/logout');

        $this->post('/login', ['username' => 'pupil', 'password' => 'password'])
            ->assertRedirect('/dashboard');
    }
}
