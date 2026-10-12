<?php

namespace Tests\Feature;

use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AiClientTest extends TestCase
{
    public function test_openrouter_free_fallback_runs_before_discovered_models_and_preserves_quota_errors(): void
    {
        config(['xplora.ai.base_url' => 'https://openrouter.ai/api/v1', 'xplora.ai.model' => 'primary:free', 'xplora.ai.fallback_models' => [], 'xplora.ai.max_attempts' => 2]);
        Http::fake([
            'openrouter.ai/api/v1/models' => Http::response(['data' => []]),
            'openrouter.ai/api/v1/chat/completions' => Http::sequence()->push([], 429)->push(['choices' => [['message' => ['content' => '{"ok":true}']]]])->push([], 429)->pushFailedConnection(),
        ]);
        $client = app(AiClient::class);
        $this->assertSame(['ok' => true], $client->json('Teacher', 'Lesson'));
        Http::assertSent(fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions' && $request['model'] === 'openrouter/free');

        $this->assertNull($client->json('Teacher', 'Lesson'));
        $this->assertStringContainsString('rate-limited', $client->failureMessage());
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'xplora.ai.enabled' => true,
            'xplora.ai.api_key' => 'secret-test-key',
            'xplora.ai.base_url' => 'https://ai.example.test/v1',
        ]);
        Http::preventStrayRequests();
    }

    #[TestWith([401, 'rejected access'])]
    #[TestWith([402, 'insufficient credits'])]
    #[TestWith([429, 'rate-limited'])]
    #[TestWith([503, 'could not complete'])]
    public function test_provider_failures_explain_the_problem_without_exposing_provider_content(int $status, string $message): void
    {
        Http::fake(['ai.example.test/*' => Http::response(['error' => ['message' => 'private provider details']], $status)]);
        Log::spy();
        $client = app(AiClient::class);

        $this->assertNull($client->json('Private lesson', 'Private topic'));

        $this->assertStringContainsString($message, $client->failureMessage());
        Log::shouldHaveReceived('warning')->once()->with('AI generation request failed.', [
            'status' => $status, 'model' => config('xplora.ai.model'),
        ]);
        Http::assertSentCount(1);
    }

    public function test_connection_failure_returns_an_actionable_message(): void
    {
        Http::fake(['ai.example.test/*' => Http::failedConnection()]);
        $client = app(AiClient::class);

        $this->assertNull($client->json('Teacher', 'Topic'));

        $this->assertStringContainsString('could not be reached', $client->failureMessage());
    }

    public function test_successful_retry_clears_the_previous_failure(): void
    {
        Http::fake(['ai.example.test/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => '{unfinished']]]])
            ->push(['choices' => [['message' => ['content' => '{"rounds":[]}']]]])]);
        $client = app(AiClient::class);

        $this->assertNull($client->json('Teacher', 'Topic'));
        $this->assertStringContainsString('incomplete or unreadable', $client->failureMessage());

        $this->assertSame(['rounds' => []], $client->json('Teacher', 'Topic'));
        $this->assertNull($client->failureMessage());
        Http::assertSentCount(2);
    }

    public function test_missing_credentials_explain_configuration_without_contacting_the_provider(): void
    {
        config(['xplora.ai.api_key' => null]);
        Http::fake();
        $client = app(AiClient::class);

        $this->assertNull($client->json('Teacher', 'Topic'));
        $this->assertStringContainsString('not configured', $client->failureMessage());
        Http::assertNothingSent();
    }
}
