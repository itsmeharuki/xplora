<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AppAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->useEnvironmentPath(sys_get_temp_dir())
            ->loadEnvironmentFrom('xplora-access-'.bin2hex(random_bytes(8)).'.env');
    }

    private function writeEnvironment(string $contents): string
    {
        $path = $this->app->environmentFilePath();
        file_put_contents($path, $contents);
        $this->beforeApplicationDestroyed(static function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });

        return $path;
    }

    public function test_environment_edits_apply_on_the_next_request_without_reloading_cached_configuration(): void
    {
        config(['app_access.enabled' => true]);
        $path = $this->writeEnvironment("XPLORA_APP_ENABLED=true\n");
        $this->get('/login')->assertOk();

        file_put_contents($path, "XPLORA_APP_ENABLED=false\n");
        $this->get('/login')->assertPaymentRequired()->assertSee('Contact developer Haruki');

        file_put_contents($path, "XPLORA_APP_ENABLED=true\n");
        $this->get('/login')->assertOk();
        $this->assertTrue(config('app_access.enabled'), 'Live toggles must not mutate the cached app configuration.');
    }

    public function test_true_in_the_live_environment_overrides_a_cached_disabled_setting(): void
    {
        config(['app_access.enabled' => false]);
        $this->writeEnvironment("XPLORA_APP_ENABLED=true\n");

        $this->get('/login')->assertOk();
    }

    public function test_atomic_environment_file_replacement_is_visible_on_the_next_request(): void
    {
        config(['app_access.enabled' => true]);
        $path = $this->writeEnvironment("XPLORA_APP_ENABLED=true\n");
        $this->get('/login')->assertOk();

        file_put_contents($path.'.replacement', "XPLORA_APP_ENABLED=false\n");
        rename($path.'.replacement', $path);

        $this->get('/login')->assertPaymentRequired();
    }

    #[TestWith(['XPLORA_APP_ENABLED="false" # payment pending', false])]
    #[TestWith(["export XPLORA_APP_ENABLED='true'", true])]
    #[TestWith(['XPLORA_APP_ENABLED=invalid', false])]
    #[TestWith(['XPLORA_APP_ENABLED="unterminated', false])]
    #[TestWith(['# XPLORA_APP_ENABLED=false', true])]
    public function test_the_live_flag_handles_quotes_comments_and_invalid_values(string $line, bool $enabled): void
    {
        config(['app_access.enabled' => true]);
        $this->writeEnvironment($line."\n");

        $response = $this->get('/login');
        if ($enabled) {
            $response->assertOk();
        } else {
            $response->assertPaymentRequired();
        }
    }

    public function test_reading_the_flag_does_not_reload_other_environment_settings(): void
    {
        config(['app_access.enabled' => true, 'app.name' => 'Xplora']);
        $this->writeEnvironment("APP_NAME=UnrelatedChangedValue\nMALFORMED_OTHER_SETTING=\"unterminated\nXPLORA_APP_ENABLED=false\n");

        $this->get('/login')->assertPaymentRequired()->assertSee('Contact developer Haruki');

        $this->assertSame('Xplora', config('app.name'));
    }

    public function test_the_enabled_app_keeps_the_existing_login_page(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    #[TestWith(['/'])]
    #[TestWith(['/login'])]
    #[TestWith(['/register'])]
    #[TestWith(['/dashboard'])]
    #[TestWith(['/learn'])]
    #[TestWith(['/admin'])]
    #[TestWith(['/teacher'])]
    #[TestWith(['/generation/unknown'])]
    public function test_disabled_app_shows_the_payment_notice_instead_of_app_pages(string $path): void
    {
        config(['app_access.enabled' => false]);

        $response = $this->get($path)->assertPaymentRequired()->assertViewIs('app-access-disabled')
            ->assertSee('Payment required')->assertSee('Contact developer Haruki')
            ->assertDontSee('data-page=', false);

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_disabled_app_blocks_json_writes_without_creating_users(): void
    {
        config(['app_access.enabled' => false]);

        $this->postJson('/register', ['username' => 'blocked-registration', 'password' => 'secret-password',
            'password_confirmation' => 'secret-password'])->assertPaymentRequired()->assertExactJson([
                'message' => 'Payment is required to access this application. Please contact developer Haruki to arrange payment and restore access.',
            ]);

        $this->assertDatabaseCount('users', 0);
    }

    #[TestWith(['system_admin'])]
    #[TestWith(['content_admin'])]
    #[TestWith(['teacher'])]
    #[TestWith(['student'])]
    public function test_disabled_app_blocks_existing_accounts_without_logging_them_out(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        config(['app_access.enabled' => false]);

        $this->actingAs($user)->get('/dashboard')->assertPaymentRequired();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    #[TestWith(['GET', '/dashboard'])]
    #[TestWith(['POST', '/register'])]
    public function test_inertia_requests_reload_to_the_standalone_notice_without_running_actions(string $method, string $path): void
    {
        config(['app_access.enabled' => false]);

        $this->call($method, $path, server: ['HTTP_X_INERTIA' => 'true'])
            ->assertConflict()->assertHeader('X-Inertia-Location', route('welcome'));

        $this->assertDatabaseCount('users', 0);
    }

    public function test_health_check_remains_available_when_access_is_disabled(): void
    {
        config(['app_access.enabled' => false]);

        $this->get('/up')->assertOk()->assertDontSee('Payment required');
    }

    public function test_switching_back_to_true_restores_the_existing_app(): void
    {
        config(['app_access.enabled' => false]);
        $this->get('/login')->assertPaymentRequired();
        config(['app_access.enabled' => true]);

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }
}
