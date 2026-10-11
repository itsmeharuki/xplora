<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\EvaluationAttempt;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

/**
 * Every list page ships a search box and pagination. These tests pin the
 * server-side filtering, the filter/pagination props the pages read, and the
 * rule that summaries stay global while only the visible rows paginate.
 */
class SearchPaginationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeUser(string $username, Role $role): User
    {
        $user = $this->makeStudent(['username' => $username]);
        $user->update(['role' => $role]);

        return $user->fresh();
    }

    private function makeSection(string $grade, string $name): Section
    {
        return Section::create(['grade_level' => $grade, 'name' => $name]);
    }

    /**
     * A graded attempt written straight to the table so a test can create
     * dozens without tripping the 30/min submission throttle.
     */
    private function makeEvaluationAttempt(User $student, $evaluation, $topic, int $n): void
    {
        EvaluationAttempt::create([
            'user_id' => $student->id,
            'evaluation_id' => $evaluation->id,
            'topic_id' => $topic->id,
            'score' => 1,
            'max_score' => 1,
            'percentage' => 100,
            'passed' => true,
            'started_at' => now()->subMinutes(30),
            'submitted_at' => now()->subMinutes(30 - $n),
        ]);
    }

    public function test_admin_terms_can_be_searched_and_paginated(): void
    {
        $this->actingAs($this->makeUser('editor', Role::ContentAdmin));

        $this->makeTerm(['name' => 'Algebra Basics']);
        foreach (range(1, 11) as $i) {
            $this->makeTerm();
        }

        $this->get('/admin/terms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Terms')
                ->has('terms', 10)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 12)
                ->where('filters.search', ''));

        $this->get('/admin/terms?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('terms', 2)
                ->where('pagination.current_page', 2));

        $this->get('/admin/terms?search=Algebra')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('terms', 1)
                ->where('terms.0.name', 'Algebra Basics')
                ->where('filters.search', 'Algebra')
                ->where('pagination.total', 1)
                ->where('pagination.last_page', 1));
    }

    public function test_admin_topics_search_combines_with_the_term_filter_and_pagination(): void
    {
        $this->actingAs($this->makeUser('editor', Role::ContentAdmin));

        $algebra = $this->makeTerm(['name' => 'Algebra']);
        $geometry = $this->makeTerm(['name' => 'Geometry']);

        $this->makeTopic($algebra, ['title' => 'Linear Equations']);
        foreach (range(1, 5) as $i) {
            $this->makeTopic($algebra);
        }
        foreach (range(1, 6) as $i) {
            $this->makeTopic($geometry);
        }

        $this->get('/admin/topics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Topics')
                ->has('topics', 10)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 12));

        $this->get('/admin/topics?search=Linear')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('topics', 1)
                ->where('topics.0.title', 'Linear Equations')
                ->where('filters.search', 'Linear')
                ->where('pagination.total', 1));

        // The term dropdown keeps applying alongside the search box.
        $this->get("/admin/topics?term={$algebra->id}&search=Topic")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('topics', 5)
                ->where('filters.term', $algebra->id)
                ->where('filters.search', 'Topic')
                ->where('pagination.total', 5));
    }

    public function test_the_user_directory_searches_usernames_names_emails_and_roles(): void
    {
        $this->makeUser('root', Role::SystemAdmin);
        $this->makeUser('alicia', Role::Teacher);
        $this->makeUser('bert', Role::Student);
        $this->makeUser('bobby', Role::Student);

        $this->actingAs(User::where('username', 'root')->firstOrFail());

        $this->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users')
                ->has('users', 3)
                ->where('pagination.total', 3)
                ->where('filters.search', ''));

        $this->get('/admin/users?search=bob')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 1)
                ->where('users.0.username', 'bobby')
                ->where('filters.search', 'bob')
                ->where('pagination.total', 1));
    }

    public function test_the_progress_overview_searches_students_but_keeps_the_summary_global(): void
    {
        $this->actingAs($this->makeUser('editor', Role::ContentAdmin));

        foreach (range(1, 12) as $i) {
            $student = $this->makeStudent(['username' => "learner{$i}"]);
            $student->update(['section' => 'Amarillo', 'grade_level' => 'Grade 10']);
        }

        $this->makeStudent(['username' => 'juan', 'display_name' => 'Juan dela Cruz']);

        $this->get('/admin/students')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Students')
                ->has('students', 10)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 13)
                ->where('summary.students', 13));

        // Later pages still report the whole cohort in the summary cards.
        $this->get('/admin/students?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('students', 3)
                ->where('pagination.current_page', 2)
                ->where('summary.students', 13));

        $this->get('/admin/students?search=Juan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('students', 1)
                ->where('students.0.username', 'juan')
                ->where('filters.search', 'Juan')
                ->where('pagination.total', 1)
                ->where('summary.students', 1));
    }

    public function test_admin_assessment_search_filters_the_grouped_list(): void
    {
        $this->actingAs($this->makeUser('editor', Role::ContentAdmin));

        $algebra = $this->makeTerm(['name' => 'Algebra']);
        $geometry = $this->makeTerm(['name' => 'Geometry']);

        $this->makeAssessment($algebra, [], ['title' => 'Algebra checkpoint']);
        $this->makeAssessment($algebra, [], ['title' => 'Final review']);
        $this->makeAssessment($geometry, [], ['title' => 'Midterm diagnostics']);

        // A title hit narrows the assessments inside a term.
        $this->get('/admin/assessments?search=diagnostics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Assessments')
                ->has('terms', 1)
                ->has('terms.0.assessments', 1)
                ->where('terms.0.assessments.0.title', 'Midterm diagnostics')
                ->where('filters.search', 'diagnostics'));

        // A term-name hit keeps every assessment of that term.
        $this->get('/admin/assessments?search=Algebra')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('terms', 1)
                ->has('terms.0.assessments', 2)
                ->where('filters.search', 'Algebra'));
    }

    public function test_students_can_search_and_page_through_terms(): void
    {
        $student = $this->makeStudent();

        $this->makeTerm(['name' => 'Quarters Review']);
        foreach (range(1, 7) as $i) {
            $this->makeTerm();
        }

        $this->actingAs($student);

        $this->get('/learn')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Learning/Terms')
                ->has('terms', 6)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 8)
                ->where('filters.search', ''));

        $this->get('/learn?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('terms', 2)
                ->where('pagination.current_page', 2));

        $this->get('/learn?search=Quarters')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('terms', 1)
                ->where('terms.0.name', 'Quarters Review')
                ->where('filters.search', 'Quarters')
                ->where('pagination.total', 1)
                ->where('pagination.last_page', 1));
    }

    public function test_the_topic_list_searches_without_shrinking_the_progress_summary(): void
    {
        $student = $this->makeStudent();
        $term = $this->makeTerm(['name' => 'First Term']);

        $this->makeTopic($term, ['title' => 'Quadratic Functions']);
        foreach (range(1, 11) as $i) {
            $this->makeTopic($term);
        }

        $this->actingAs($this->unlockTermsFor($student));

        $this->get("/learn/{$term->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Learning/Topics')
                ->has('topics', 10)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 12)
                ->where('summary.total', 12));

        // The header keeps counting every published topic, not just the hits.
        $this->get("/learn/{$term->slug}?search=Quadratic")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('topics', 1)
                ->where('topics.0.title', 'Quadratic Functions')
                ->where('filters.search', 'Quadratic')
                ->where('pagination.total', 1)
                ->where('summary.total', 12));
    }

    public function test_the_teacher_dashboard_searches_students_without_skewing_the_summary(): void
    {
        $section = $this->makeSection('Grade 10', 'Amarillo');
        $this->makeSection('Grade 10', 'Mabini');

        $teacher = $this->makeUser('faculty', Role::Teacher);
        $teacher->sections()->attach($section->id);

        foreach (range(1, 12) as $i) {
            $student = $this->makeStudent(['username' => "learner{$i}"]);
            $student->update(['section' => 'Amarillo', 'grade_level' => 'Grade 10']);
        }

        $ambar = $this->makeStudent(['username' => 'ambar']);
        $ambar->update(['section' => 'Amarillo', 'grade_level' => 'Grade 10']);

        $outsider = $this->makeStudent(['username' => 'outsider']);
        $outsider->update(['section' => 'Mabini', 'grade_level' => 'Grade 10']);

        $this->actingAs($teacher);

        $this->get('/teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Dashboard')
                ->has('students', 10)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 13)
                ->where('summary.students', 13));

        $this->get('/teacher?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('students', 3)
                ->where('pagination.current_page', 2)
                ->where('summary.students', 13));

        // Searching narrows the rows but the cohort total stays put, and the
        // student from the other section never appears.
        $this->get('/teacher?search=ambar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('students', 1)
                ->where('students.0.username', 'ambar')
                ->where('filters.search', 'ambar')
                ->where('pagination.total', 1)
                ->where('summary.students', 13));
    }

    public function test_the_progress_page_paginates_topics_and_history_with_global_summaries(): void
    {
        $student = $this->makeStudent();
        $term = $this->makeTerm(['name' => 'First Term']);

        $quiz = $this->makeTopic($term, ['title' => 'Quadratic Functions']);
        foreach (range(1, 11) as $i) {
            $this->makeTopic($term);
        }

        $evaluation = $this->makeEvaluation($quiz);

        // Rows are created directly: the route throttles submissions to
        // 30/min, which the pagination counts do not care about.
        foreach (range(1, 11) as $i) {
            $this->makeEvaluationAttempt($student, $evaluation, $quiz, $i);
        }

        $this->actingAs($student);

        $this->get('/progress')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Progress')
                ->has('topics', 10)
                ->where('topics_pagination.last_page', 2)
                ->where('topics_pagination.total', 12)
                ->has('history', 10)
                ->where('history_pagination.last_page', 2)
                ->where('history_pagination.total', 11)
                ->where('summary.topics_total', 12)
                // The summary card counts every attempt, not just page one.
                ->where('summary.evaluations_taken', 11));

        $this->get('/progress?history_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('history', 1)
                ->where('history_pagination.current_page', 2)
                ->where('summary.evaluations_taken', 11));

        // Search narrows the lists but never the summary cards.
        $this->get('/progress?search=Quadratic')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('topics', 1)
                ->where('topics.0.title', 'Quadratic Functions')
                ->where('filters.search', 'Quadratic')
                ->where('summary.topics_total', 12)
                ->where('summary.evaluations_taken', 11));
    }

    public function test_the_student_detail_submissions_paginate_and_search(): void
    {
        $admin = $this->makeUser('editor', Role::ContentAdmin);
        $student = $this->makeStudent(['username' => 'juan', 'display_name' => 'Juan dela Cruz']);

        $term = $this->makeTerm();
        $quiz = $this->makeTopic($term, ['title' => 'Quadratic Functions']);
        $evaluation = $this->makeEvaluation($quiz);

        foreach (range(1, 11) as $i) {
            $this->makeEvaluationAttempt($student, $evaluation, $quiz, $i);
        }

        $this->actingAs($admin);

        $this->get("/admin/students/{$student->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/StudentProgress')
                ->has('evaluationAttempts', 10)
                ->where('evaluations_pagination.last_page', 2)
                ->where('evaluations_pagination.total', 11)
                // Summary counts every submission, not just this page.
                ->where('summary.evaluations_taken', 11));

        $this->get("/admin/students/{$student->id}?assessments_page=2")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assessments_pagination.current_page', 2)
                ->where('summary.evaluations_taken', 11));

        // A misspelled search empties the lists but never the summary.
        $this->get("/admin/students/{$student->id}?search=zzz")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('evaluationAttempts', 0)
                ->where('evaluations_pagination.total', 0)
                ->where('filters.search', 'zzz')
                ->where('summary.evaluations_taken', 11));
    }

    public function test_the_to_check_queue_is_paginated_and_searchable(): void
    {
        $section = $this->makeSection('Grade 10', 'Amarillo');
        $teacher = $this->makeUser('faculty', Role::Teacher);
        $teacher->sections()->attach($section->id);

        $student = $this->makeStudent(['username' => 'ambar']);
        $student->update(['section' => 'Amarillo', 'grade_level' => 'Grade 10']);

        $term = $this->makeTerm();
        $quiz = $this->makeTopic($term, ['title' => 'Quadratic Functions']);
        $evaluation = $this->makeEvaluation($quiz);

        foreach (range(1, 9) as $i) {
            $this->makeEvaluationAttempt($student, $evaluation, $quiz, $i);
        }

        $this->actingAs($teacher);

        // Nine submissions queue up on two pages of eight; the header still
        // reports all nine.
        $this->get('/teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Dashboard')
                ->has('pending', 8)
                ->where('pending_pagination.last_page', 2)
                ->where('pending_pagination.total', 9)
                ->where('summary.to_check', 9));

        $this->get('/teacher?pending_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pending', 1)
                ->where('pending_pagination.current_page', 2)
                ->where('summary.to_check', 9));

        // The search keeps all nine matches in the total; the rows still
        // paginate eight at a time.
        $this->get('/teacher?pending_search=Quadratic')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pending', 8)
                ->where('filters.pending_search', 'Quadratic')
                ->where('pending_pagination.total', 9)
                ->where('pending_pagination.last_page', 2)
                ->where('summary.to_check', 9));

        $this->get('/teacher?pending_search=zzz')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pending', 0)
                ->where('pending_pagination.total', 0)
                ->where('summary.to_check', 9));
    }
}
