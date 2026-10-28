<?php

namespace App\Services\Ai;

use Closure;
use Illuminate\Http\Client\Batch;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Minimal OpenAI-compatible chat client.
 *
 * Works with any provider that implements POST {base_url}/chat/completions
 * (OpenAI, Groq, OpenRouter, Together, a local gateway, ...). When no key
 * is configured `configured()` is false and callers fall back to the
 * deterministic generators, so nothing breaks in offline installs.
 */
class AiClient
{
    private ?string $failure = null;

    public function failureMessage(): ?string
    {
        return $this->configured()
            ? $this->failure
            : 'AI generation is not configured. Ask the administrator to enable it and configure a provider API key.';
    }

    public function configured(): bool
    {
        return (bool) config('xplora.ai.enabled') && (filled(config('xplora.ai.api_key')) || filled(config('xplora.ai.nvidia.api_key')));
    }

    /**
     * @param  list<array{system: string, user: string, max_tokens: int, accept: Closure}>  $requests
     * @return list<array<string, mixed>|null>
     */
    public function jsonMany(array $requests, float $deadline, ?Closure $onResult = null, bool $retryFailed = true): array
    {
        $model = (string) config('xplora.ai.nvidia.quiz_model', config('xplora.ai.nvidia.model'));
        if (count($requests) <= 1 || blank(config('xplora.ai.nvidia.api_key'))) {
            $results = [];
            foreach ($requests as $index => $request) {
                $result = $this->json($request['system'], $request['user'], $request['max_tokens'], $request['accept'], $deadline, $model);
                $results[] = $result;
                if ($result !== null && $onResult !== null) {
                    $onResult($index, $result);
                }
            }

            return $results;
        }
        if (! $this->configured() || $deadline <= microtime(true)) {
            return array_fill(0, count($requests), null);
        }
        $concurrency = max(1, min(3, (int) config('xplora.ai.quiz_concurrency', 3)));
        $waves = (int) ceil(count($requests) / $concurrency);
        $timeout = min(max(1, (int) config('xplora.ai.timeout')), ($deadline - microtime(true)) / $waves);
        $reported = [];
        try {
            $responses = Http::batch(function (Batch $batch) use ($requests, $model, $timeout): array {
                $pending = [];
                foreach ($requests as $index => $request) {
                    $pending[] = $batch->as((string) $index)->withToken(config('xplora.ai.nvidia.api_key'))
                        ->acceptJson()->connectTimeout(min(5, $timeout))->timeout($timeout)
                        ->post(rtrim(config('xplora.ai.nvidia.base_url'), '/').'/chat/completions', $this->payload($model, $request['system'], $request['user'], $request['max_tokens']));
                }

                return $pending;
            })->concurrency($concurrency)
                ->progress(function (Batch $batch, int|string $key, Response $response) use ($requests, $onResult, &$reported): void {
                    $index = (int) $key;
                    $content = $response->json('choices.0.message.content');
                    $decoded = is_string($content) ? $this->decode($content) : null;
                    if ($response->successful() && $decoded !== null && $response->json('choices.0.finish_reason') !== 'length' && $requests[$index]['accept']($decoded) && $onResult !== null) {
                        $onResult($index, $decoded);
                        $reported[$index] = $decoded;
                    }
                })->send();
        } catch (Throwable $exception) {
            Log::warning('AI assessment batch interrupted.', ['exception_type' => $exception::class]);
            $responses = [];
        }
        $results = [];
        foreach ($requests as $index => $request) {
            if (isset($reported[$index])) {
                $results[] = $reported[$index];

                continue;
            }
            $response = $responses[(string) $index] ?? null;
            $content = $response instanceof Response && $response->successful() ? $response->json('choices.0.message.content') : null;
            $decoded = is_string($content) ? $this->decode($content) : null;
            if ($decoded !== null && $response->json('choices.0.finish_reason') !== 'length' && $request['accept']($decoded)) {
                $results[] = $decoded;
            } else {
                Log::warning('AI assessment batch needs retry.', ['model' => $model, 'batch' => $index,
                    'status' => $response instanceof Response ? $response->status() : null,
                    'finish_reason' => $response instanceof Response ? $response->json('choices.0.finish_reason') : null]);
                $results[] = $retryFailed
                    ? $this->json($request['system'], $request['user'], $request['max_tokens'], $request['accept'], $deadline, $model)
                    : null;
            }
            if ($results[$index] !== null && ! isset($reported[$index]) && $onResult !== null) {
                $onResult($index, $results[$index]);
            }
        }

        return $results;
    }

    /** @return array<string, mixed> */
    private function payload(string $model, string $system, string $user, int $maxTokens): array
    {
        return [
            'model' => $model,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'temperature' => str_contains($model, 'nemotron-3-ultra') || str_contains($model, 'kimi-k3') ? 1 : 0.2,
            'max_tokens' => $maxTokens, 'response_format' => ['type' => 'json_object'],
            ...(str_contains($model, 'kimi-k3') ? ['reasoning_effort' => 'low'] : []),
            ...(str_contains($model, 'nemotron-3') ? ['chat_template_kwargs' => ['enable_thinking' => false]] : []),
        ];
    }

    /**
     * Ask the model for a JSON document.
     *
     * @param  list<string>  $fallbackModels
     * @return array<string, mixed>|null
     */
    public function json(string $system, string $user, int $maxTokens = 1600, ?Closure $accept = null, ?float $deadline = null, ?string $model = null, array $fallbackModels = []): ?array
    {
        $this->failure = null;
        if (! $this->configured()) {
            return null;
        }
        $deadline = min($deadline ?? PHP_FLOAT_MAX, microtime(true) + max(1, (int) config('xplora.ai.total_timeout', 90)));
        $nvidia = filled(config('xplora.ai.nvidia.api_key'));
        if ($nvidia) {
            return $this->request($system, $user, $maxTokens, $accept, $deadline,
                (string) config('xplora.ai.nvidia.base_url'), (string) config('xplora.ai.nvidia.api_key'), array_values(array_unique($model !== null
                    ? [$model, ...$fallbackModels]
                    : [(string) config('xplora.ai.nvidia.model'), ...config('xplora.ai.nvidia.fallback_models', [])])));
        }
        if (filled(config('xplora.ai.api_key'))) {
            $result = $this->request($system, $user, $maxTokens, $accept, $deadline,
                (string) config('xplora.ai.base_url'), (string) config('xplora.ai.api_key'), $this->models());
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    /** @param list<string> $models @return array<string, mixed>|null */
    private function request(string $system, string $user, int $maxTokens, ?Closure $accept, float $deadline, string $baseUrl, string $apiKey, array $models): ?array
    {
        $this->failure = null;
        $providerFailure = null;

        if (! $this->configured()) {
            return null;
        }

        $deadline = min($deadline ?? PHP_FLOAT_MAX, microtime(true) + max(1, (int) config('xplora.ai.total_timeout', 90)));
        $attempts = max(1, min(20, (int) config('xplora.ai.max_attempts', 8)));
        if (parse_url($baseUrl, PHP_URL_HOST) === 'integrate.api.nvidia.com') {
            $attempts = min($attempts, count($models));
        } elseif (! in_array('openrouter/free', $models, true)) {
            $attempts = min($attempts, count($models));
        }
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt === 1 && parse_url($baseUrl, PHP_URL_HOST) === 'openrouter.ai') {
                $models = array_values(array_unique([
                    ...$models, ...$this->availableFreeModels($deadline),
                ]));
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                break;
            }
            $model = $models[min($attempt, count($models) - 1)];
            $nvidia = parse_url($baseUrl, PHP_URL_HOST) === 'integrate.api.nvidia.com';
            $requestKey = 'ai:nvidia:pending:'.hash('sha256', json_encode([$apiKey, $model, $system, $user, $maxTokens], JSON_THROW_ON_ERROR));
            $started = microtime(true);
            $requestTimeout = min(max(1, (int) config('xplora.ai.timeout')), $remaining);
            if ($attempt === 0 && count($models) > 1) {
                $requestTimeout = min($requestTimeout, max(1, $remaining * 0.6));
                if (parse_url($baseUrl, PHP_URL_HOST) === 'integrate.api.nvidia.com') {
                    $requestTimeout = min($requestTimeout, max(1, (int) config('xplora.ai.nvidia.fallback_after', 15)));
                }
            }
            try {
                $pendingId = $nvidia ? Cache::get($requestKey) : null;
                if (is_string($pendingId)) {
                    $response = new Response(new \GuzzleHttp\Psr7\Response(202, ['NVCF-REQID' => $pendingId]));
                } else {
                    $response = Http::withToken($apiKey)
                        ->acceptJson()
                        ->withHeaders($nvidia ? ['NVCF-POLL-SECONDS' => (string) max(1, min(60, (int) floor($requestTimeout)))] : [])
                        ->connectTimeout(min(5, $remaining))
                        ->timeout($requestTimeout)
                        ->post(rtrim($baseUrl, '/').'/chat/completions', $this->payload($model, $system, $user, $maxTokens));
                }
                if ($nvidia && $response->status() === 202) {
                    $response = $this->awaitNvidiaResult($response, $apiKey, $deadline, $requestKey);
                    if ($response->status() === 202) {
                        $this->failure = 'The AI provider accepted the request but is still processing it. Your topic is saved; retry to check the same request without generating it again.';

                        return null;
                    }
                }

                if (! $response->successful()) {
                    $this->failure = match ($response->status()) {
                        401, 403 => 'The AI provider rejected access. Ask the administrator to check the API key and model permissions.',
                        402 => 'The AI provider has insufficient credits. Ask the administrator to check the provider account.',
                        404 => 'The configured AI model is unavailable at the provider generation endpoint. Ask the administrator to update the model settings.',
                        429 => 'The AI provider is rate-limited or its quota is exhausted. Please try again later, or ask the administrator to check the provider limits.',
                        503, 504 => 'The AI provider could not complete generation because its model service is unavailable. Your topic is saved; retry later.',
                        default => 'The AI provider could not complete generation. Please try again later; if this continues, ask the administrator to check the provider and model settings.',
                    };
                    if (in_array($response->status(), [401, 402, 403, 429], true)) {
                        $providerFailure ??= $this->failure;
                    }
                    Log::warning('AI generation request failed.', [
                        'status' => $response->status(),
                        'model' => $model,
                    ]);

                    if ($response->status() === 401) {
                        break;
                    }

                    continue;
                }

                $content = data_get($response->json(), 'choices.0.message.content');

                $decoded = is_string($content) ? $this->decode($content) : null;
                if (data_get($response->json(), 'choices.0.finish_reason') === 'length' || $decoded === null || ($accept !== null && ! $accept($decoded))) {
                    $this->failure = 'The AI provider returned incomplete or unreadable content. Please try generating again.';
                    Log::warning('AI generation returned invalid JSON.', [
                        'model' => $model,
                        'finish_reason' => data_get($response->json(), 'choices.0.finish_reason'),
                    ]);

                    continue;
                }
                $this->failure = null;

                return $decoded;
            } catch (Throwable $exception) {
                preg_match('/cURL error (\d+)/', $exception->getMessage(), $curlError);
                $this->failure = 'The AI provider could not be reached or took too long to respond. Please try again later.';
                if (($curlError[1] ?? null) === '28') {
                    $this->failure = 'The AI model did not respond within its time limit. Your topic is saved; retry to resume its completed stages.';
                }
                Log::warning('AI generation connection failed.', ['exception_type' => $exception::class,
                    'model' => $model, 'host' => parse_url($baseUrl, PHP_URL_HOST),
                    'curl_errno' => isset($curlError[1]) ? (int) $curlError[1] : null,
                    'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)]);
                if ($nvidia && Cache::has($requestKey)) {
                    break;
                }

            }
        }

        $this->failure = $providerFailure ?? $this->failure ?? 'AI generation reached its time limit. Please retry in a moment.';

        return null;
    }

    private function awaitNvidiaResult(Response $response, string $apiKey, float $deadline, string $requestKey): Response
    {
        $requestId = $response->header('NVCF-REQID');
        if (! is_string($requestId) || ! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $requestId)) {
            $this->failure = 'The AI provider returned a pending response without a valid request ID. Please retry later.';

            return new Response(new \GuzzleHttp\Psr7\Response(502));
        }
        Cache::put($requestKey, $requestId, now()->addMinutes(10));
        while ($response->status() === 202 && ($remaining = $deadline - microtime(true)) > 0) {
            $response = Http::withToken($apiKey)->acceptJson()->withoutRedirecting()
                ->withHeaders(['NVCF-POLL-SECONDS' => (string) min(5, max(0, (int) floor($remaining - 1)))])
                ->connectTimeout(min(3, $remaining))->timeout(min(8, $remaining))
                ->get('https://api.nvcf.nvidia.com/v2/nvcf/pexec/status/'.$requestId);
            if ($response->status() === 202) {
                Sleep::usleep((int) min(200000, max(0, ($deadline - microtime(true)) * 1000000)));
            }
        }
        if ($response->status() !== 202) {
            Cache::forget($requestKey);
        }

        return $response;
    }

    /** @return list<string> */
    private function models(): array
    {
        $primary = (string) config('xplora.ai.model');
        $fallbacks = array_values(array_filter(config('xplora.ai.fallback_models', []),
            fn ($model): bool => is_string($model) && (str_ends_with($model, ':free') || $model === 'openrouter/free')));
        if (parse_url((string) config('xplora.ai.base_url'), PHP_URL_HOST) === 'openrouter.ai') {
            $fallbacks[] = 'openrouter/free';
        }

        return array_values(array_unique([$primary, ...$fallbacks]));
    }

    /** @return list<string> */
    private function availableFreeModels(float $deadline): array
    {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            return [];
        }
        try {
            return Cache::remember('ai:openrouter:free-models:v1', now()->addMinutes(30), function () use ($remaining): array {
                $response = Http::acceptJson()->connectTimeout(min(3, $remaining))->timeout(min(5, $remaining))
                    ->get('https://openrouter.ai/api/v1/models');
                if (! $response->successful()) {
                    return [];
                }

                return collect($response->json('data', []))->filter(fn ($model): bool => is_array($model)
                    && is_string($model['id'] ?? null) && str_ends_with($model['id'], ':free')
                    && isset($model['pricing']['prompt'], $model['pricing']['completion'])
                    && (float) $model['pricing']['prompt'] === 0.0 && (float) $model['pricing']['completion'] === 0.0
                    && in_array('response_format', $model['supported_parameters'] ?? [], true))
                    ->pluck('id')->unique()->values()->all();
            });
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $content): ?array
    {
        $content = trim($content);

        // Strip ```json ... ``` fences some models insist on adding.
        $content = preg_replace('~^```(?:json)?\s*|\s*```$~i', '', $content) ?? $content;

        $decoded = json_decode(trim($content), true);

        if (is_array($decoded)) {
            return $decoded;
        }

        // Last resort: grab the outermost JSON object/array.
        $start = strcspn($content, '{[');
        $endObject = strrpos($content, '}');
        $endArray = strrpos($content, ']');
        $end = max($endObject ?: -1, $endArray ?: -1);

        if ($start < strlen($content) && $end > $start) {
            $decoded = json_decode(substr($content, $start, $end - $start + 1), true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
