<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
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
        if (! $this->configured()) {
            return null;
        }

        try {
            $response = Http::withToken((string) config('xplora.ai.api_key'))
                ->acceptJson()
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
                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');

            return is_string($content) ? $this->decode($content) : null;
        } catch (Throwable) {
            // Never let a generation failure break a teacher's save.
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
