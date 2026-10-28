<?php

namespace App\Services\YouTube;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Scrapes YouTube's public search results page and extracts video metadata.
 *
 * No API key is required: we read the `ytInitialData` JSON that YouTube
 * embeds in the page. Results are cached so a lesson video is looked up
 * once, not on every request. If YouTube changes its markup or is
 * unreachable, the caller simply receives an empty list.
 */
class YouTubeSearch
{
    /**
     * @return array<int, array{id: string, title: string, author: ?string, duration_seconds: int, thumbnail: ?string, url: string}>
     */
    public function search(string $query, ?int $limit = null): array
    {
        $query = trim($query);

        if ($query === '' || ! config('xplora.youtube.enabled')) {
            return [];
        }

        $limit ??= (int) config('xplora.youtube.results');
        $limit = max(1, $limit);

        $hours = max(1, (int) config('xplora.youtube.cache_minutes'));
        $cacheKey = 'youtube:search:v2:'.md5(mb_strtolower($query).'|'.$limit);

        return Cache::remember($cacheKey, now()->addMinutes($hours), function () use ($query, $limit) {
            return $this->fetch($query, $limit);
        });
    }

    /**
     * @return array<int, array{id: string, title: string, author: ?string, duration_seconds: int, thumbnail: ?string, url: string}>
     */
    private function fetch(string $query, int $limit): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])
                ->connectTimeout(3)
                ->timeout(max(1, min(8, (int) config('xplora.youtube.request_timeout'))))
                ->get('https://www.youtube.com/results', [
                    'search_query' => $query,
                    'hl' => 'en',
                    'gl' => 'US',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parse($response->body(), $limit);
        } catch (Throwable) {
            // Network failure must never break lesson saving.
            return [];
        }
    }

    /**
     * @return array<int, array{id: string, title: string, author: ?string, duration_seconds: int, thumbnail: ?string, url: string}>
     */
    private function parse(string $html, int $limit): array
    {
        $json = $this->initialDataJson($html);

        if ($json === null) {
            return [];
        }

        $out = [];
        $this->collectVideoRenderers($json, $out, $limit);

        return $out;
    }

    private function initialDataJson(string $html): ?array
    {
        if (! preg_match('~ytInitialData\s*=\s*(\{.+?\})\s*;\s*</script>~s', $html, $matches)
            && ! preg_match('~ytInitialData\s*=\s*(\{.+?\});~s', $html, $matches)) {
            return null;
        }

        $data = json_decode($matches[1], true);

        return is_array($data) ? $data : null;
    }

    /**
     * Walk the nested render tree looking for every `videoRenderer`.
     *
     * @param  array<int, array<string, mixed>>  $out
     */
    private function collectVideoRenderers(mixed $node, array &$out, int $limit): void
    {
        if (count($out) >= $limit || ! is_array($node)) {
            return;
        }

        if (isset($node['videoRenderer']) && is_array($node['videoRenderer'])) {
            $video = $this->mapRenderer($node['videoRenderer']);

            if ($video !== null) {
                $out[] = $video;

                if (count($out) >= $limit) {
                    return;
                }
            }
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $this->collectVideoRenderers($value, $out, $limit);

                if (count($out) >= $limit) {
                    return;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $renderer
     * @return array{id: string, title: string, author: ?string, duration_seconds: int, thumbnail: ?string, url: string}|null
     */
    private function mapRenderer(array $renderer): ?array
    {
        $id = $renderer['videoId'] ?? null;

        if (! is_string($id) || $id === '') {
            return null;
        }

        $title = data_get($renderer, 'title.runs.0.text')
            ?? $renderer['title']['simpleText']
            ?? null;

        if (! is_string($title) || trim($title) === '') {
            return null;
        }

        $lengthText = data_get($renderer, 'lengthText.simpleText');
        $duration = is_string($lengthText) ? $this->durationFromText($lengthText) : 0;

        $thumbnails = data_get($renderer, 'thumbnail.thumbnails');
        $thumbnail = is_array($thumbnails) && $thumbnails !== []
            ? (string) data_get(end($thumbnails), 'url')
            : null;

        return [
            'id' => $id,
            'title' => $title,
            'description' => collect(data_get($renderer, 'detailedMetadataSnippets.0.snippetText.runs',
                data_get($renderer, 'descriptionSnippet.runs', [])))->pluck('text')->implode(' '),
            'author' => data_get($renderer, 'ownerText.runs.0.text')
                ?? data_get($renderer, 'longBylineText.runs.0.text'),
            'duration_seconds' => $duration,
            'thumbnail' => $thumbnail,
            'url' => 'https://www.youtube.com/watch?v='.$id,
        ];
    }

    /**
     * Convert "3:45" or "1:02:30" into seconds.
     */
    private function durationFromText(string $text): int
    {
        if (! preg_match('~^(\d+):(\d{1,2})(?::(\d{1,2}))?$~', trim($text), $matches)) {
            return 0;
        }

        $parts = array_map('intval', array_slice($matches, 1));

        return match (count($parts)) {
            2 => $parts[0] * 60 + $parts[1],
            3 => $parts[0] * 3600 + $parts[1] * 60 + $parts[2],
            default => 0,
        };
    }
}
