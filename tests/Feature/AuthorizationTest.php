<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_guests_are_redirected_from_student_pages(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/learn')->assertRedirect('/login');
        $this->get('/progress')->assertRedirect('/login');
    }

    public function test_student_cannot_access_administration(): void
    {
        $student = $this->makeStudent();
        $this->actingAs($student);

        $this->get('/admin')->assertForbidden();
        $this->get('/admin/terms')->assertForbidden();
        $this->get('/admin/topics')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_content_administrator_can_access_content_administration(): void
    {
        $term = $this->makeTerm();
        $student = $this->makeStudent(['username' => 'editor']);
        $student->update(['role' => Role::ContentAdmin]);
        $this->actingAs($student);

        $this->get('/admin')->assertOk();
        $this->get('/admin/terms')->assertOk();
        $this->get('/admin/topics')->assertOk();

        // Content admins must not manage users (system administration).
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_system_administrator_can_manage_users(): void
    {
        $admin = $this->makeStudent(['username' => 'root']);
        $admin->update(['role' => Role::SystemAdmin]);
        $this->actingAs($admin);

        $this->get('/admin/users')->assertOk();
    }

    public function test_correct_answers_are_never_exposed_before_submission(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $this->attachQuestion($evaluation, $this->makeNumericQuestion($topic, '3'));
        $this->attachQuestion($evaluation, $this->makeChoiceQuestion($topic, [
            ['label' => 'a', 'value' => 'a', 'correct' => false],
            ['label' => 'b', 'value' => 'b', 'correct' => true],
        ]));

        $student = $this->makeStudent();
        $this->actingAs($this->unlockTermsFor($student));

        $this->prepareQuizFor($student, $topic);
        $response = $this->get("/learn/{$term->slug}/{$topic->slug}/evaluation");

        $response->assertOk();
        $response->assertDontSee('correct_answer', false);
        $response->assertDontSee('is_correct', false);
    }

    public function test_student_progress_page_only_shows_own_data(): void
    {
        $owner = $this->makeStudent();
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);

        $this->actingAs($this->unlockTermsFor($owner));
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
            'answers' => [(string) $question->id => '3'],
        ])->assertRedirect();

        $attempt = $owner->evaluationAttempts()->first();
        $this->get("/results/evaluations/{$attempt->id}")->assertOk();

        $intruder = $this->makeStudent();
        $this->actingAs($intruder);
        $this->get("/results/evaluations/{$attempt->id}")->assertForbidden();
    }

    public function test_admin_cannot_create_a_term_without_content_permission(): void
    {
        $student = $this->makeStudent();
        $this->actingAs($student);

        $this->post('/admin/terms', ['name' => 'Sneaky', 'order' => 1, 'status' => 'published'])
            ->assertForbidden();

        $this->assertDatabaseMissing('terms', ['name' => 'Sneaky']);
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        $this->makeStudent(['username' => 'brute', 'password' => bcrypt('password')]);

        foreach (range(1, 6) as $attempt) {
            $this->post('/login', [
                'username' => 'brute',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('username');
        }

        // The next attempt must be refused: either the per-username lockout
        // (validation error) or the endpoint throttle (HTTP 429).
        $response = $this->post('/login', ['username' => 'brute', 'password' => 'password']);

        $blockedByLockout = session('errors') !== null;
        $blockedByThrottle = $response->status() === 429;

        $this->assertTrue(
            $blockedByLockout || $blockedByThrottle,
            'Repeated failed logins must be blocked',
        );
    }
}
