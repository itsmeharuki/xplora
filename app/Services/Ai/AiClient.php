<?php

namespace App\Services\Ai;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
     * Ask the model for a JSON document.
     *
     * @return array<string, mixed>|null
     */
    public function json(string $system, string $user, int $maxTokens = 1600, ?Closure $accept = null, ?float $deadline = null): ?array
    {
        $this->failure = null;
        if (! $this->configured()) {
            return null;
        }
        $deadline = min($deadline ?? PHP_FLOAT_MAX, microtime(true) + max(1, (int) config('xplora.ai.total_timeout', 90)));
        $nvidia = filled(config('xplora.ai.nvidia.api_key'));
        if (filled(config('xplora.ai.api_key'))) {
            $primaryDeadline = $nvidia ? min($deadline, microtime(true) + max(1, ($deadline - microtime(true)) * 0.6)) : $deadline;
            $result = $this->request($system, $user, $maxTokens, $accept, $primaryDeadline,
                (string) config('xplora.ai.base_url'), (string) config('xplora.ai.api_key'), $this->models());
            if ($result !== null) {
                return $result;
            }
        }
        if ($nvidia) {
            return $this->request($system, $user, $maxTokens, $accept, $deadline,
                (string) config('xplora.ai.nvidia.base_url'), (string) config('xplora.ai.nvidia.api_key'), [(string) config('xplora.ai.nvidia.model')]);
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
        if (! in_array('openrouter/free', $models, true)) {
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
            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->connectTimeout(min(5, $remaining))
                    ->timeout(min(max(1, (int) config('xplora.ai.timeout')), $remaining))
                    ->post(rtrim($baseUrl, '/').'/chat/completions', [
                        'model' => $model,
                        'messages' => [
                            ['role' => 'system', 'content' => $system],
                            ['role' => 'user', 'content' => $user],
                        ],
                        'temperature' => 0.2,
                        'max_tokens' => $maxTokens,
                        'response_format' => ['type' => 'json_object'],
                    ]);

                if (! $response->successful()) {
                    $this->failure = match ($response->status()) {
                        401, 403 => 'The AI provider rejected access. Ask the administrator to check the API key and model permissions.',
                        402 => 'The AI provider has insufficient credits. Ask the administrator to check the provider account.',
                        429 => 'The AI provider is rate-limited or its quota is exhausted. Please try again later, or ask the administrator to check the provider limits.',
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
                $this->failure = 'The AI provider could not be reached or took too long to respond. Please try again later.';
                Log::warning('AI generation connection failed.', ['exception_type' => $exception::class]);

            }
        }

        $this->failure = $providerFailure ?? $this->failure ?? 'AI generation reached its time limit. Please retry in a moment.';

        return null;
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
