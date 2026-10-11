<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Role $role, array $overrides = []): User
    {
        static $count = 0;
        $count++;

        return User::create(array_merge([
            'username' => $overrides['username'] ?? 'user'.$count,
            'email' => $overrides['email'] ?? "user{$count}@xplora.test",
            'password' => bcrypt('password'),
            'role' => $role,
            'display_name' => $overrides['display_name'] ?? 'User '.$count,
        ], $overrides));
    }

    public function test_profile_settings_page_is_available_to_every_role(): void
    {
        foreach ([Role::Student, Role::ContentAdmin, Role::SystemAdmin] as $role) {
            $user = $this->makeUser($role);

            $this->actingAs($user)
                ->get('/profile')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Student/Profile')
                    ->where('profile.username', $user->username)
                    ->where('profile.role', $role->value)
                    ->has('avatars'));
        }
    }

    public function test_guest_cannot_open_profile_settings(): void
    {
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_profile_details_can_be_updated(): void
    {
        $user = $this->makeUser(Role::Student);
        $user->update(['section' => 'Amarillo', 'grade_level' => 'Grade 10']);
        $this->actingAs($user);

        $this->patch('/profile', [
            'display_name' => 'Joshua Cruz',
            'email' => 'joshua@xplora.test',
            'grade_level' => '10',
            // Attempted self-transfer into a different class.
            'section' => 'Mabini',
        ])->assertRedirect();

        $user->refresh();

        $this->assertSame('Joshua Cruz', $user->display_name);
        $this->assertSame('joshua@xplora.test', $user->email);
        $this->assertSame('10', $user->grade_level);
        // Sections are administrator-managed: a profile update must never
        // move a student into another teacher's class.
        $this->assertSame('Amarillo', $user->section);
    }

    public function test_avatar_must_be_one_of_the_configured_avatars(): void
    {
        $allowed = config('xplora.avatars');
        $user = $this->makeUser(Role::Student);
        $this->actingAs($user);

        $this->patch('/profile', ['avatar' => $allowed[0]])->assertRedirect();
        $this->assertSame($allowed[0], $user->refresh()->avatar);

        $this->patch('/profile', ['avatar' => '<script>'])->assertSessionHasErrors('avatar');
        $this->assertSame($allowed[0], $user->refresh()->avatar);
    }

    public function test_email_must_be_unique_across_accounts(): void
    {
        $taken = $this->makeUser(Role::Student, ['email' => 'taken@xplora.test']);
        $user = $this->makeUser(Role::Student);

        $this->actingAs($user)
            ->patch('/profile', ['email' => $taken->email])
            ->assertSessionHasErrors('email');

        // Keeping your own email while editing other fields is fine.
        $this->actingAs($taken)
            ->patch('/profile', ['email' => 'taken@xplora.test', 'display_name' => 'Renamed'])
            ->assertRedirect();

        $this->assertSame('Renamed', $taken->refresh()->display_name);
    }

    public function test_username_change_requires_the_current_password(): void
    {
        $user = $this->makeUser(Role::Student, ['username' => 'oldhandle']);
        $this->actingAs($user);

        $this->patch('/profile/username', [
            'username' => 'newhandle',
            'current_password' => 'wrong-password',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame('oldhandle', $user->refresh()->username);

        $this->patch('/profile/username', [
            'username' => 'newhandle',
            'current_password' => 'password',
        ])->assertRedirect();

        $this->assertSame('newhandle', $user->refresh()->username);
    }

    public function test_username_must_be_unique_and_well_formed(): void
    {
        $this->makeUser(Role::Student, ['username' => 'takenhandle']);
        $user = $this->makeUser(Role::Student, ['username' => 'mine']);
        $this->actingAs($user);

        $this->patch('/profile/username', [
            'username' => 'takenhandle',
            'current_password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->patch('/profile/username', [
            'username' => 'bad handle!',
            'current_password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->assertSame('mine', $user->refresh()->username);
    }

    public function test_password_change_requires_current_password_and_updates_it(): void
    {
        $user = $this->makeUser(Role::Student);
        $this->actingAs($user);

        $this->patch('/profile/password', [
            'current_password' => 'wrong-password',
            'password' => 'brand-new-secret',
            'password_confirmation' => 'brand-new-secret',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));

        $this->patch('/profile/password', [
            'current_password' => 'password',
            'password' => 'brand-new-secret',
            'password_confirmation' => 'brand-new-secret',
        ])->assertRedirect();

        $this->assertTrue(Hash::check('brand-new-secret', $user->refresh()->password));
    }

    public function test_password_change_rejects_short_passwords(): void
    {
        $user = $this->makeUser(Role::Student);
        $this->actingAs($user);

        $this->patch('/profile/password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_registering_with_an_email_persists_it(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);

        $this->post('/register', [
            'username' => 'emailee',
            'email' => 'emailee@xplora.test',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-0005',
            'grade_level' => $section->grade_level,
            'section' => $section->name,
        ])->assertRedirect('/login');

        $user = User::where('username', 'emailee')->first();

        $this->assertNotNull($user);
        $this->assertSame('emailee@xplora.test', $user->email);
        $this->assertSame(ApprovalStatus::Pending, $user->approval_status);
        $this->assertGuest();
    }
}
