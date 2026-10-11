<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_cannot_supply_its_own_approval_or_admin_role(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);

        $this->post('/register', [
            'username' => 'waiting',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-1234',
            'grade_level' => $section->grade_level,
            'section' => $section->name,
            'role' => Role::SystemAdmin->value,
            'approval_status' => ApprovalStatus::Approved->value,
        ])->assertRedirect('/login');

        $user = User::where('username', 'waiting')->firstOrFail();
        $this->assertSame(Role::Student, $user->role);
        $this->assertSame(ApprovalStatus::Pending, $user->approval_status);
        $this->assertGuest();
    }

    public function test_pending_and_rejected_accounts_cannot_sign_in_even_with_remember_me(): void
    {
        foreach ([ApprovalStatus::Pending, ApprovalStatus::Rejected] as $status) {
            $user = User::factory()->create(['approval_status' => $status]);

            $this->post('/login', [
                'username' => $user->username,
                'password' => 'password',
                'remember' => true,
            ])->assertSessionHasErrors(['username' => $status->signInMessage()]);

            $this->assertGuest();
            $this->assertNull($user->fresh()->last_login_at);
        }
    }

    public function test_wrong_password_does_not_reveal_approval_status(): void
    {
        $user = User::factory()->pending()->create();

        $this->post('/login', ['username' => $user->username, 'password' => 'wrong'])
            ->assertSessionHasErrors(['username' => 'Those credentials do not match an account.']);

        $this->assertGuest();
    }

    public function test_an_unapproved_authenticated_session_cannot_read_or_change_a_profile(): void
    {
        foreach ([ApprovalStatus::Pending, ApprovalStatus::Rejected] as $status) {
            $user = User::factory()->create(['approval_status' => $status]);
            $originalName = $user->display_name;

            $this->actingAs($user)->get('/progress')
                ->assertRedirect('/login')->assertSessionHas('error', $status->signInMessage());
            $this->assertGuest();

            $this->actingAs($user)->patch('/profile', ['display_name' => 'Bypassed'])
                ->assertRedirect('/login');
            $this->assertSame($originalName, $user->fresh()->display_name);
            $this->assertGuest();
        }
    }

    public function test_only_system_administrators_can_review_registrations(): void
    {
        $user = User::factory()->pending()->create();

        foreach ([Role::Student, Role::Teacher, Role::ContentAdmin] as $role) {
            $actor = User::factory()->create(['role' => $role]);

            $this->actingAs($actor)->patch("/admin/users/{$user->id}/approval", [
                'approval_status' => ApprovalStatus::Approved->value,
            ])->assertForbidden();

            $this->assertSame(ApprovalStatus::Pending, $user->fresh()->approval_status);
        }

        $this->post('/logout');
        $this->patch("/admin/users/{$user->id}/approval", ['approval_status' => 'approved'])
            ->assertRedirect('/login');
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_accepting_a_registration_enables_sign_in_and_records_the_decision(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $user = User::factory()->pending()->create();

        $this->actingAs($admin)->from('/admin/users')->patch("/admin/users/{$user->id}/approval", [
            'approval_status' => 'approved',
        ])->assertRedirect('/admin/users')->assertSessionHas('success');

        $this->assertSame(ApprovalStatus::Approved, $user->fresh()->approval_status);
        $this->assertSame(1, AuditLog::where('action', 'user.registration_accepted')->count());
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_rejecting_a_registration_keeps_the_account_disabled_and_records_the_decision(): void
    {
        $user = User::factory()->pending()->create();

        $this->actingAs(User::factory()->systemAdmin()->create())
            ->patch("/admin/users/{$user->id}/approval", ['approval_status' => 'rejected'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(ApprovalStatus::Rejected, $user->fresh()->approval_status);
        $this->assertSame(1, AuditLog::where('action', 'user.registration_rejected')->count());
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasErrors(['username' => ApprovalStatus::Rejected->signInMessage()]);
        $this->assertGuest();
    }

    public function test_user_management_excludes_all_administrators_and_filters_by_status(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $contentAdmin = User::factory()->contentAdmin()->create();
        User::factory()->create();
        User::factory()->create(['role' => Role::Teacher]);
        User::factory()->pending()->create(['username' => 'waiting']);
        User::factory()->rejected()->create();

        $this->actingAs($admin)->get('/admin/users')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 4)
                ->where('pagination.total', 4)
                ->where('users.0.username', 'waiting')
                ->where('summary.pending', 1)
                ->where('summary.approved', 2)
                ->where('summary.rejected', 1)
                ->where('users', fn (mixed $rows): bool => collect($rows)->pluck('id')->intersect([$admin->id, $contentAdmin->id])->isEmpty()));

        $this->get('/admin/users?status=pending&search=waiting')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 1)
                ->where('users.0.approval_status', 'pending')
                ->where('filters.status', 'pending')
                ->where('filters.search', 'waiting')
                ->where('summary.approved', 2));
    }

    public function test_administrator_accounts_cannot_be_accepted_or_rejected(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $otherAdmin = User::factory()->contentAdmin()->pending()->create();

        $this->actingAs($admin)->patch("/admin/users/{$admin->id}/approval", ['approval_status' => 'rejected'])
            ->assertNotFound();
        $this->patch("/admin/users/{$otherAdmin->id}/approval", ['approval_status' => 'approved'])
            ->assertNotFound();

        $this->assertSame(ApprovalStatus::Approved, $admin->fresh()->approval_status);
        $this->assertSame(ApprovalStatus::Pending, $otherAdmin->fresh()->approval_status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_invalid_or_stale_decisions_do_not_change_the_account(): void
    {
        $user = User::factory()->pending()->create();
        $this->actingAs(User::factory()->systemAdmin()->create());

        $this->patch("/admin/users/{$user->id}/approval", ['approval_status' => 'pending'])
            ->assertSessionHasErrors('approval_status');
        $this->assertSame(ApprovalStatus::Pending, $user->fresh()->approval_status);

        $this->patch("/admin/users/{$user->id}/approval", ['approval_status' => 'approved'])->assertRedirect();
        $this->patch("/admin/users/{$user->id}/approval", ['approval_status' => 'rejected'])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertSame(ApprovalStatus::Approved, $user->fresh()->approval_status);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_pending_users_cannot_be_promoted_before_review(): void
    {
        $user = User::factory()->pending()->create();

        $this->actingAs(User::factory()->systemAdmin()->create())
            ->patch("/admin/users/{$user->id}/role", ['role' => Role::SystemAdmin->value])
            ->assertForbidden();

        $this->assertSame(Role::Student, $user->fresh()->role);
        $this->assertSame(ApprovalStatus::Pending, $user->fresh()->approval_status);
    }

    public function test_resetting_a_password_does_not_bypass_approval(): void
    {
        $user = User::factory()->pending()->create(['email' => 'waiting@example.test']);
        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secret-password',
            'password_confirmation' => 'new-secret-password',
        ])->assertRedirect('/login');

        $this->assertSame(ApprovalStatus::Pending, $user->fresh()->approval_status);
        $this->post('/login', ['username' => $user->username, 'password' => 'new-secret-password'])
            ->assertSessionHasErrors(['username' => ApprovalStatus::Pending->signInMessage()]);
        $this->assertGuest();
    }

    public function test_admin_created_teacher_accounts_are_active_immediately(): void
    {
        $this->actingAs(User::factory()->systemAdmin()->create())->post('/admin/users', [
            'username' => 'newteacher',
            'password' => 'teacher-password',
        ])->assertRedirect();

        $this->assertSame(ApprovalStatus::Approved, User::where('username', 'newteacher')->firstOrFail()->approval_status);
    }
}
