<?php

namespace Tests\Feature;

use App\Services\Ai\AiClient;
use App\Services\Ai\TopicQuestionGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AiFallbackTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function configureAi(): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test',
            'xplora.ai.base_url' => 'https://openrouter.ai/api/v1', 'xplora.ai.model' => 'main:free',
            'xplora.ai.fallback_models' => ['backup:free', 'paid/model', 'second:free'], 'xplora.ai.max_attempts' => 4]);
        Http::preventStrayRequests();
    }

    private function answer(array $payload): array
    {
        return ['choices' => [['message' => ['content' => json_encode($payload)]]]];
    }

    #[TestWith([429])]
    #[TestWith([503])]
    #[TestWith([402])]
    public function test_provider_failure_routes_through_free_alternatives_without_using_paid_models(int $status): void
    {
        $this->configureAi();
        Http::fake([
            'openrouter.ai/api/v1/models' => Http::response(['data' => []]),
            'openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push([], $status)->push($this->answer(['wrong' => true]))->push($this->answer(['questions' => ['ready']])),
        ]);
        $client = app(AiClient::class);
        $result = $client->json('Generate JSON', 'Linear equations', accept: fn (array $data): bool => isset($data['questions']));

        $this->assertSame(['questions' => ['ready']], $result);
        $this->assertNull($client->failureMessage());
        $this->assertSame(['main:free', 'backup:free', 'second:free'], Http::recorded()
            ->filter(fn ($pair): bool => $pair[0]->method() === 'POST')->map(fn ($pair) => $pair[0]['model'])->values()->all());
    }

    public function test_catalogue_adds_only_available_free_json_models_after_primary_failure(): void
    {
        $this->configureAi();
        config()->set('xplora.ai.fallback_models', []);
        Http::fake([
            'openrouter.ai/api/v1/models' => Http::response(['data' => [
                ['id' => 'available:free', 'pricing' => ['prompt' => '0', 'completion' => '0'], 'supported_parameters' => ['response_format']],
                ['id' => 'paid:free', 'pricing' => ['prompt' => '1', 'completion' => '1'], 'supported_parameters' => ['response_format']],
            ]]),
            'openrouter.ai/api/v1/chat/completions' => Http::sequence()->push([], 503)->push([], 503)->push($this->answer(['ready' => true])),
        ]);

        $this->assertSame(['ready' => true], app(AiClient::class)->json('JSON', 'Math'));
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request['model'] === 'available:free');
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST' && $request['model'] === 'paid:free');
    }

    public function test_invalid_question_answers_try_another_model_before_storing_anything(): void
    {
        $this->configureAi();
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Linear equations']);
        $question = ['type' => 'numeric', 'prompt' => 'Solve x + 2 = 5', 'answer' => '3', 'explanation' => 'Subtract two.'];
        Http::fake([
            'openrouter.ai/api/v1/models' => Http::response(['data' => []]),
            'openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push($this->answer(['questions' => [[...$question, 'answer' => 'not a number']]]))
                ->push($this->answer(['questions' => [$question]])),
        ]);

        $this->assertSame([$question], app(TopicQuestionGenerator::class)->generate($topic, 1));
        $this->assertDatabaseCount('questions', 0);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request['model'] === 'backup:free');
    }

    public function test_exhausted_models_return_a_retryable_failure_and_stop_at_the_attempt_limit(): void
    {
        $this->configureAi();
        Http::fake(['openrouter.ai/api/v1/models' => Http::response(['data' => []]), '*' => Http::response([], 503)]);
        $client = app(AiClient::class);

        $this->assertNull($client->json('JSON', 'Math'));
        $this->assertNotNull($client->failureMessage());
        $this->assertSame(4, Http::recorded()->filter(fn ($pair): bool => $pair[0]->method() === 'POST')->count());
    }

    public function test_invalid_credentials_stop_without_retrying_the_entire_catalogue(): void
    {
        $this->configureAi();
        Http::fake(['*' => Http::response([], 401)]);

        $this->assertNull(app(AiClient::class)->json('JSON', 'Math'));
        Http::assertSentCount(1);
    }

    public function test_expired_generation_budget_stops_without_making_another_provider_request(): void
    {
        $this->configureAi();
        Http::fake();
        $client = app(AiClient::class);

        $this->assertNull($client->json('JSON', 'Math', deadline: microtime(true) - 1));
        $this->assertNotNull($client->failureMessage());
        Http::assertNothingSent();
    }
}
