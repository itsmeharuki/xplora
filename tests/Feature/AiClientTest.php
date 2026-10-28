<?php

namespace Tests\Feature;

use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AiClientTest extends TestCase
{
    public function test_configured_module_fallback_recovers_when_lightning_is_unavailable(): void
    {
        config(['xplora.ai.enabled' => true, 'xplora.ai.nvidia.api_key' => 'nvidia-test-key']);
        Http::preventStrayRequests();
        Http::fake(['integrate.api.nvidia.com/*' => fn ($request) => $request['model'] === 'nvidia/nemotron-3.5-super-vl-120b-a12b'
            ? Http::response(['choices' => [['message' => ['content' => '{"valid":true}'], 'finish_reason' => 'stop']]])
            : Http::response([], 504)]);

        $client = app(AiClient::class);
        $this->assertSame(['valid' => true], $client->json('Return validated JSON', 'Mathematics',
            accept: fn (array $data): bool => ($data['valid'] ?? null) === true,
            model: config('xplora.ai.nvidia.module_model'),
            fallbackModels: config('xplora.ai.nvidia.module_fallback_models')));
        $this->assertNull($client->failureMessage());
        Http::assertSentCount(2);
    }

    public function test_pending_nvidia_response_is_polled_and_validated_instead_of_regenerated(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.timeout' => 30]);
        $requestId = '12345678-1234-1234-1234-123456789abc';
        Http::fake([
            'integrate.api.nvidia.com/*' => Http::response([], 202, ['NVCF-REQID' => $requestId]),
            'api.nvcf.nvidia.com/v2/nvcf/pexec/status/'.$requestId => Http::response([
                'choices' => [['message' => ['content' => '{"ok":true}'], 'finish_reason' => 'stop']],
            ]),
        ]);

        $this->assertSame(['ok' => true], app(AiClient::class)->json('Return JSON', 'Math',
            accept: fn (array $data): bool => ($data['ok'] ?? null) === true, model: 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request->hasHeader('NVCF-POLL-SECONDS', '30'));
        Http::assertSentCount(2);
    }

    public function test_retry_resumes_an_accepted_request_after_poll_timeout_without_another_post(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key']);
        $requestId = '22345678-1234-1234-1234-123456789abc';
        Http::fake([
            'integrate.api.nvidia.com/*' => Http::response([], 202, ['NVCF-REQID' => $requestId]),
            'api.nvcf.nvidia.com/v2/nvcf/pexec/status/'.$requestId => Http::sequence()
                ->pushFailedConnection('cURL error 28: timed out')
                ->push(['choices' => [['message' => ['content' => '{"ok":true}'], 'finish_reason' => 'stop']]]),
        ]);
        $client = app(AiClient::class);

        $this->assertNull($client->json('Return JSON', 'Math', model: 'nvidia/nemotron-3.5-lightning-30b-a3b', fallbackModels: ['nvidia/nemotron-3-super-120b-a12b']));
        $this->assertSame(['ok' => true], $client->json('Return JSON', 'Math', model: 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        $posts = collect(Http::recorded())->filter(fn ($record): bool => $record[0]->method() === 'POST');
        $this->assertCount(1, $posts);
        Http::assertSentCount(3);
    }

    public function test_pending_response_without_a_valid_request_id_never_sends_credentials_to_an_untrusted_url(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key']);
        Http::fake(['integrate.api.nvidia.com/*' => Http::response([], 202, ['NVCF-REQID' => 'https://attacker.test'])]);

        $this->assertNull(app(AiClient::class)->json('Return JSON', 'Math', model: 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        Http::assertSentCount(1);
    }

    public function test_explicit_module_model_can_fail_over_after_timeout_and_still_requires_validated_json(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.max_attempts' => 2]);
        Http::fake(['integrate.api.nvidia.com/*' => Http::sequence()->pushFailedConnection('cURL error 28: timed out')
            ->push(['choices' => [['message' => ['content' => '{"valid":true}'], 'finish_reason' => 'stop']]])]);
        $client = app(AiClient::class);

        $this->assertSame(['valid' => true], $client->json('Return JSON', 'Math topic',
            accept: fn (array $data): bool => ($data['valid'] ?? null) === true,
            model: 'nvidia/nemotron-3.5-lightning-30b-a3b', fallbackModels: ['nvidia/nemotron-3-super-120b-a12b']));
        $this->assertNull($client->failureMessage());
        Http::assertSent(fn ($request): bool => $request['model'] === 'nvidia/nemotron-3-super-120b-a12b');
        Http::assertSentCount(2);
    }

    public function test_timeout_diagnostics_include_safe_transport_details_without_logging_secrets(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key']);
        Http::fake(['integrate.api.nvidia.com/*' => Http::failedConnection('cURL error 28: request containing private prompt and key')]);
        Log::spy();
        $client = app(AiClient::class);

        $this->assertNull($client->json('Return JSON', 'Private topic', model: 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        $this->assertStringContainsString('did not respond within its time limit', $client->failureMessage());
        Log::shouldHaveReceived('warning')->once()->with('AI generation connection failed.', \Mockery::on(
            fn (array $context): bool => $context['curl_errno'] === 28
                && $context['model'] === 'nvidia/nemotron-3.5-lightning-30b-a3b'
                && ! str_contains(json_encode($context), 'private prompt') && ! str_contains(json_encode($context), 'nvidia-test-key')));
        Http::assertSentCount(1);
    }

    public function test_module_batches_return_failed_results_without_repeating_requests_when_retry_is_disabled(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key']);
        Http::fake(['integrate.api.nvidia.com/*' => Http::response([], 503)]);
        $request = ['system' => 'Return JSON', 'user' => 'Math quiz', 'max_tokens' => 100,
            'accept' => fn (array $data): bool => isset($data['ok'])];

        $this->assertSame([null, null], app(AiClient::class)->jsonMany([$request, $request], microtime(true) + 10, retryFailed: false));
        Http::assertSentCount(2);
    }

    public function test_a_single_nvidia_model_is_not_repeated_after_a_connection_failure(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.nvidia.fallback_models' => [],
            'xplora.ai.max_attempts' => 8]);
        Http::fake(['integrate.api.nvidia.com/*' => Http::failedConnection()]);

        $this->assertNull(app(AiClient::class)->json('Return JSON', 'Math quiz'));
        Http::assertSentCount(1);
    }

    public function test_assessment_batches_use_the_fast_model_with_thinking_disabled(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.nvidia.model' => 'nvidia/nemotron-3-super-120b-a12b',
            'xplora.ai.nvidia.quiz_model' => 'nvidia/nemotron-3.5-lightning-30b-a3b']);
        Http::fake(['integrate.api.nvidia.com/*' => Http::response(['choices' => [['message' => ['content' => '{"ok":true}'], 'finish_reason' => 'stop']]])]);
        $request = ['system' => 'Return JSON', 'user' => 'Math quiz', 'max_tokens' => 100, 'accept' => fn (array $data): bool => ($data['ok'] ?? false) === true];

        $this->assertSame([['ok' => true]], app(AiClient::class)->jsonMany([$request], microtime(true) + 10));
        Http::assertSent(fn ($request): bool => $request['model'] === 'nvidia/nemotron-3.5-lightning-30b-a3b'
            && $request['chat_template_kwargs']['enable_thinking'] === false);
    }

    public function test_pooled_generation_retries_only_the_failed_batch_and_preserves_successful_results(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.nvidia.fallback_models' => [], 'xplora.ai.max_attempts' => 1]);
        $calls = [];
        Http::fake(['integrate.api.nvidia.com/*' => function ($request) use (&$calls) {
            $name = $request['messages'][1]['content'];
            $calls[$name] = ($calls[$name] ?? 0) + 1;
            if ($name === 'second' && $calls[$name] === 1) {
                return Http::response([], 503);
            }

            return Http::response(['choices' => [['message' => ['content' => json_encode(['batch' => $name])], 'finish_reason' => 'stop']]]);
        }]);
        $requests = array_map(fn (string $name): array => ['system' => 'Return JSON', 'user' => $name, 'max_tokens' => 100,
            'accept' => fn (array $data): bool => ($data['batch'] ?? null) === $name], ['first', 'second', 'third']);
        $reported = [];
        $results = app(AiClient::class)->jsonMany($requests, microtime(true) + 30, function (int $index, array $data) use (&$reported): void {
            $reported[] = $data['batch'];
        });
        $this->assertSame([['batch' => 'first'], ['batch' => 'second'], ['batch' => 'third']], $results);
        $this->assertSame(['first', 'third', 'second'], $reported);
        $this->assertSame(['first' => 1, 'second' => 2, 'third' => 1], $calls);
        Http::assertSentCount(4);
    }

    public function test_nvidia_falls_back_to_another_nvidia_model_without_calling_openrouter(): void
    {
        config(['xplora.ai.nvidia.api_key' => 'nvidia-test-key', 'xplora.ai.nvidia.model' => 'nvidia/nemotron-3-ultra-550b-a55b',
            'xplora.ai.nvidia.fallback_models' => ['nvidia/nemotron-3-super-120b-a12b'], 'xplora.ai.max_attempts' => 3,
            'xplora.ai.base_url' => 'https://openrouter.ai/api/v1']);
        Http::fake(['integrate.api.nvidia.com/*' => Http::sequence()->push([], 503)->push([
            'choices' => [['message' => ['content' => '{"valid":true}'], 'finish_reason' => 'stop']],
        ])]);

        $this->assertSame(['valid' => true], app(AiClient::class)->json('Return JSON', 'Math'));
        Http::assertSent(fn ($request): bool => $request['model'] === 'nvidia/nemotron-3-super-120b-a12b'
            && $request->hasHeader('Authorization', 'Bearer nvidia-test-key'));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'openrouter.ai'));
        Http::assertSentCount(2);
    }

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
    #[TestWith([404, 'model is unavailable'])]
    #[TestWith([429, 'rate-limited'])]
    #[TestWith([503, 'could not complete'])]
    #[TestWith([504, 'model service is unavailable'])]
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
