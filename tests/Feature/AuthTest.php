<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_with_a_username_and_password(): void
    {
        $this->post('/register', [
            'username' => 'joseph10',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertRedirect('/dashboard');

        $user = User::where('username', 'joseph10')->first();

        $this->assertNotNull($user);
        $this->assertSame(Role::Student, $user->role);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_duplicate_usernames_are_rejected(): void
    {
        $this->post('/register', [
            'username' => 'taken',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertRedirect('/dashboard');

        // Signing out puts us back in the guest group so the duplicate
        // username is actually validated.
        $this->post('/logout')->assertRedirect('/');

        $this->post('/register', [
            'username' => 'taken',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertSessionHasErrors('username');

        $this->assertSame(1, User::where('username', 'taken')->count());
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
