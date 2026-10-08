<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_with_a_username_and_password(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);

        $this->post('/register', [
            'username' => 'joseph10',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-0001',
            'grade_level' => $section->grade_level,
            'section' => $section->name,
        ])->assertRedirect('/dashboard');

        $user = User::where('username', 'joseph10')->first();

        $this->assertNotNull($user);
        $this->assertSame(Role::Student, $user->role);
        $this->assertSame('2026-0001', $user->id_number);
        $this->assertSame('Grade 10', $user->grade_level);
        $this->assertSame('Amarillo', $user->section);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_duplicate_usernames_are_rejected(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);
        $registration = [
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'grade_level' => $section->grade_level,
            'section' => $section->name,
        ];

        $this->post('/register', [
            ...$registration,
            'username' => 'taken',
            'id_number' => '2026-0002',
        ])->assertRedirect('/dashboard');

        // Signing out puts us back in the guest group so the duplicate
        // username is actually validated.
        $this->post('/logout')->assertRedirect('/');

        $this->post('/register', [
            ...$registration,
            'username' => 'taken',
            'id_number' => '2026-0003',
        ])->assertSessionHasErrors('username');

        $this->assertSame(1, User::where('username', 'taken')->count());
    }

    public function test_registration_requires_a_real_class_section(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);

        // No section selected at all.
        $this->post('/register', [
            'username' => 'nosection',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-0004',
            'grade_level' => 'Grade 10',
            'section' => '',
        ])->assertSessionHasErrors('section');

        // A section that does not exist.
        $this->post('/register', [
            'username' => 'nosection',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-0004',
            'grade_level' => 'Grade 10',
            'section' => 'Does Not Exist',
        ])->assertSessionHasErrors('section');

        // A real section, but the wrong grade level.
        $this->post('/register', [
            'username' => 'nosection',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'id_number' => '2026-0004',
            'grade_level' => 'Grade 11',
            'section' => $section->name,
        ])->assertSessionHasErrors('section');

        $this->assertSame(0, User::where('username', 'nosection')->count());
    }

    public function test_id_numbers_must_be_unique(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'Amarillo']);
        $registration = [
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'grade_level' => $section->grade_level,
            'section' => $section->name,
            'id_number' => '2026-0009',
        ];

        $this->post('/register', [...$registration, 'username' => 'idowner'])
            ->assertRedirect('/dashboard');

        $this->post('/logout')->assertRedirect('/');

        $this->post('/register', [...$registration, 'username' => 'idother'])
            ->assertSessionHasErrors('id_number');

        $this->assertSame(1, User::where('id_number', '2026-0009')->count());
    }

    public function test_student_can_login_and_logout(): void
    {
        User::create([
            'username' => 'joshua',
            'password' => bcrypt('password'),
            'role' => Role::Student,
        ]);

        $this->post('/login', ['username' => 'joshua', 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        $this->get('/dashboard')->assertOk();

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::create([
            'username' => 'joshua',
            'password' => bcrypt('password'),
            'role' => Role::Student,
        ]);

        $this->post('/login', ['username' => 'joshua', 'password' => 'nope'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }
}
