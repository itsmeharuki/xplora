<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

/**
 * Teachers only ever see the students registered into the sections an
 * administrator assigned to them.
 */
class TeacherScopeTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeSection(string $grade, string $name): Section
    {
        return Section::create(['grade_level' => $grade, 'name' => $name]);
    }

    private function makeTeacher(string $username = 'faculty'): User
    {
        $teacher = $this->makeStudent(['username' => $username]);
        $teacher->update(['role' => Role::Teacher]);

        return $teacher->fresh();
    }

    private function makeSystemAdmin(): User
    {
        $admin = $this->makeStudent(['username' => 'root']);
        $admin->update(['role' => Role::SystemAdmin]);

        return $admin->fresh();
    }

    public function test_registration_exposes_the_available_sections(): void
    {
        $this->makeSection('Grade 10', 'Amarillo');
        $this->makeSection('Grade 10', 'Mabini');
        $this->makeSection('Grade 11', 'Rizal');

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->has('sections', 3)
                ->has('grades', 2));
    }

    public function test_system_administrator_can_create_a_teacher_account(): void
    {
        $this->actingAs($this->makeSystemAdmin());

        $this->post('/admin/users', [
            'username' => 'delacruz',
            'display_name' => 'Maria Dela Cruz',
            'password' => 'teach-pass-1',
        ])->assertRedirect();

        $teacher = User::where('username', 'delacruz')->first();

        $this->assertNotNull($teacher);
        $this->assertSame(Role::Teacher, $teacher->role);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('teach-pass-1', $teacher->password));
    }

    public function test_only_system_administrators_can_create_teacher_accounts(): void
    {
        $content = $this->makeStudent(['username' => 'editor']);
        $content->update(['role' => Role::ContentAdmin]);

        $this->actingAs($content);
        $this->post('/admin/users', ['username' => 'sneaky', 'password' => 'teach-pass-1'])
            ->assertForbidden();

        $this->actingAs($this->makeStudent(['username' => 'pupil']));
        $this->post('/admin/users', ['username' => 'sneaky', 'password' => 'teach-pass-1'])
            ->assertForbidden();

        $this->assertSame(0, User::where('username', 'sneaky')->count());
    }

    public function test_sections_can_only_be_assigned_to_teachers(): void
    {
        $section = $this->makeSection('Grade 10', 'Amarillo');
        $admin = $this->makeSystemAdmin();
        $teacher = $this->makeTeacher();
        $student = $this->makeStudent();

        $this->actingAs($admin);

        $this->patch("/admin/users/{$teacher->id}/sections", ['sections' => [$section->id]])
            ->assertRedirect();
        // Qualified column: "id" would be ambiguous against the pivot.
        $this->assertSame([$section->id], $teacher->fresh()->sections()->pluck('sections.id')->all());

        // Non-teachers cannot be given sections.
        $this->patch("/admin/users/{$student->id}/sections", ['sections' => [$section->id]])
            ->assertForbidden();

        // A section that does not exist is rejected.
        $this->patch("/admin/users/{$teacher->id}/sections", ['sections' => [$section->id + 999]])
            ->assertSessionHasErrors('sections.0');
    }

    public function test_section_names_must_be_unique(): void
    {
        $this->makeSection('Grade 10', 'Amarillo');
        $this->actingAs($this->makeSystemAdmin());

        $this->post('/admin/sections', ['grade_level' => 'Grade 11', 'name' => 'Amarillo'])
            ->assertSessionHasErrors('name');

        $this->post('/admin/sections', ['grade_level' => 'Grade 11', 'name' => 'Rizal'])
            ->assertRedirect();

        $this->assertSame(2, Section::count());
    }

    public function test_the_teacher_dashboard_is_for_teachers_only(): void
    {
        $this->makeSection('Grade 10', 'Amarillo');

        $this->actingAs($this->makeStudent());
        $this->get('/teacher')->assertForbidden();

        $content = $this->makeStudent(['username' => 'editor']);
        $content->update(['role' => Role::ContentAdmin]);
        $this->actingAs($content);
        $this->get('/teacher')->assertForbidden();

        $this->actingAs($this->makeTeacher());
        $this->get('/teacher')->assertOk();
    }

    public function test_teachers_are_routed_away_from_the_student_dashboard(): void
    {
        $this->actingAs($this->makeTeacher());

        $this->get('/dashboard')->assertRedirect('/teacher');
    }

    public function test_a_teacher_only_sees_students_from_their_sections(): void
    {
        $own = $this->makeSection('Grade 10', 'Amarillo');
        $other = $this->makeSection('Grade 10', 'Mabini');

        $teacher = $this->makeTeacher();
        $teacher->sections()->attach($own->id);

        $mine = $this->makeStudent(['username' => 'mine']);
        $mine->update(['section' => $own->name, 'grade_level' => 'Grade 10']);

        $theirs = $this->makeStudent(['username' => 'theirs']);
        $theirs->update(['section' => $other->name, 'grade_level' => 'Grade 10']);

        $this->actingAs($teacher);

        $this->get('/teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Dashboard')
                ->has('students', 1)
                ->where('students.0.username', 'mine')
                ->has('sections', 1)
                ->where('summary.students', 1));

        $this->get('/admin/students/'.$mine->id)->assertOk();
        $this->get('/admin/students/'.$theirs->id)->assertForbidden();
    }

    public function test_a_teacher_cannot_check_submissions_outside_their_sections(): void
    {
        $own = $this->makeSection('Grade 10', 'Amarillo');
        $other = $this->makeSection('Grade 10', 'Mabini');

        $teacher = $this->makeTeacher();
        $teacher->sections()->attach($own->id);

        $mine = $this->makeStudent(['username' => 'mine']);
        $mine->update(['section' => $own->name]);

        $theirs = $this->makeStudent(['username' => 'theirs']);
        $theirs->update(['section' => $other->name]);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);

        foreach ([$mine, $theirs] as $student) {
            $this->actingAs($student);
            $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
                'answers' => [(string) $question->id => '3'],
            ])->assertRedirect();
        }

        $ownAttempt = $mine->evaluationAttempts()->firstOrFail();
        $otherAttempt = $theirs->evaluationAttempts()->firstOrFail();

        $this->actingAs($teacher);

        $this->get("/results/evaluations/{$ownAttempt->id}")->assertOk();
        $this->get("/results/evaluations/{$otherAttempt->id}")->assertForbidden();

        // The dashboard lists only their submission.
        $this->get('/teacher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pending', 1)
                ->where('pending.0.url', "/results/evaluations/{$ownAttempt->id}"));
    }

    public function test_administrators_still_see_every_student(): void
    {
        $own = $this->makeSection('Grade 10', 'Amarillo');
        $other = $this->makeSection('Grade 10', 'Mabini');

        $studentA = $this->makeStudent(['username' => 'alpha']);
        $studentA->update(['section' => $own->name]);
        $studentB = $this->makeStudent(['username' => 'bravo']);
        $studentB->update(['section' => $other->name]);

        $admin = $this->makeStudent(['username' => 'editor']);
        $admin->update(['role' => Role::ContentAdmin]);

        $this->actingAs($admin);

        $this->get('/admin/students')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('students', 2));

        $this->get('/admin/students/'.$studentA->id)->assertOk();
        $this->get('/admin/students/'.$studentB->id)->assertOk();
    }

    public function test_teachers_cannot_take_quizzes(): void
    {
        $section = $this->makeSection('Grade 10', 'Amarillo');
        $teacher = $this->makeTeacher();
        $teacher->sections()->attach($section->id);

        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $this->attachQuestion($evaluation, $this->makeNumericQuestion($topic, '3'));

        $this->actingAs($teacher);

        $this->get("/learn/{$term->slug}/{$topic->slug}/evaluation")->assertForbidden();
    }

    public function test_teacher_account_creation_is_audited(): void
    {
        $this->actingAs($this->makeSystemAdmin());

        $this->post('/admin/users', ['username' => 'audited', 'password' => 'teach-pass-1'])
            ->assertRedirect();

        $teacher = User::where('username', 'audited')->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.teacher_created',
            'target_id' => $teacher->id,
        ]);
    }

    public function test_assignments_reach_the_admin_users_page(): void
    {
        $section = $this->makeSection('Grade 10', 'Amarillo');
        $teacher = $this->makeTeacher();
        $teacher->sections()->attach($section->id);

        $this->actingAs($this->makeSystemAdmin());

        $this->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sections', 1)
                ->has('teachers', 1)
                ->where('teachers.0.section_ids', [$section->id]));
    }
}
