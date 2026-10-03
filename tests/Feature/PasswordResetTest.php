<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'username' => 'learner',
            'email' => 'learner@xplora.test',
            'password' => bcrypt('password'),
            'role' => Role::Student,
        ], $overrides));
    }

    public function test_forgot_password_page_renders(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_reset_link_request_creates_a_token_for_a_known_email(): void
    {
        $user = $this->makeUser();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_link_request_for_unknown_email_is_uniform(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@xplora.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_email_is_required_on_forgot_password_form(): void
    {
        $this->post('/forgot-password', ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');
    }

    public function test_user_can_reset_password_with_the_emailed_token(): void
    {
        $user = $this->makeUser();

        Notification::fake();

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect();

        // A row is stored (hashed) and the plain token arrives by email.
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $notification = Notification::sent($user, ResetPassword::class)->first();

        $this->assertNotNull($notification);

        $token = $notification->token;

        // The emailed link opens the reset form.
        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword'));

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'fresh-secret-123',
            'password_confirmation' => 'fresh-secret-123',
        ])->assertRedirect('/login');

        $user->refresh();
        $this->assertTrue(Hash::check('fresh-secret-123', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));

        // Token is consumed after a successful reset.
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = $this->makeUser();

        $this->post('/reset-password', [
            'token' => 'not-a-real-token',
            'email' => $user->email,
            'password' => 'fresh-secret-123',
            'password_confirmation' => 'fresh-secret-123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_create_token_helper_works_for_logged_in_profile_flow(): void
    {
        // Sanity check: broker can mint tokens used by the email flow.
        $user = $this->makeUser();

        $token = Password::broker()->createToken($user);

        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }
}
