<?php

namespace App\Services\Ai;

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
        return (bool) config('xplora.ai.enabled') && filled(config('xplora.ai.api_key'));
    }

    /**
     * Ask the model for a JSON document.
     *
     * @return array<string, mixed>|null
     */
    public function json(string $system, string $user, int $maxTokens = 1600): ?array
    {
        $this->failure = null;

        if (! $this->configured()) {
            return null;
        }

        try {
            $response = Http::withToken((string) config('xplora.ai.api_key'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout((int) config('xplora.ai.timeout'))
                ->post(rtrim((string) config('xplora.ai.base_url'), '/').'/chat/completions', [
                    'model' => config('xplora.ai.model'),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => 0.6,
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
                Log::warning('AI generation request failed.', [
                    'status' => $response->status(),
                    'model' => config('xplora.ai.model'),
                ]);

                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');

            $decoded = is_string($content) ? $this->decode($content) : null;
            if ($decoded === null) {
                $this->failure = 'The AI provider returned incomplete or unreadable content. Please try generating again.';
                Log::warning('AI generation returned invalid JSON.', [
                    'model' => config('xplora.ai.model'),
                    'finish_reason' => data_get($response->json(), 'choices.0.finish_reason'),
                ]);
            }

            return $decoded;
        } catch (Throwable $exception) {
            $this->failure = 'The AI provider could not be reached or took too long to respond. Please try again later.';
            Log::warning('AI generation connection failed.', ['exception_type' => $exception::class]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $content): ?array
    {
        $content = trim($content);

        // Strip ```json ... ``` fences some models insist on adding.
        $content = preg_replace('~^```(?:json)?\s*|\s*```$~', '', $content) ?? $content;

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
