<?php

namespace App\Services\Ai;

use App\Models\Topic;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class MathTopicResearch
{
    private const HOSTS = ['openstax.org', 'math.libretexts.org', 'tutorial.math.lamar.edu', 'www.ck12.org', 'en.wikipedia.org'];

    /** @return list<array{title: string, url: string, excerpt: string}> */
    public function handle(Topic $topic): array
    {
        if (! config('xplora.ai.research.enabled', true)) {
            return [];
        }
        $key = 'math-research:v1:'.hash('sha256', $topic->title.'|'.$topic->short_description);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $keywords = $this->keywords($topic->title);
        if ($keywords === []) {
            return [];
        }
        try {
            $responses = Http::pool(fn (Pool $pool): array => [
                $pool->as('web')->withHeaders(['User-Agent' => 'Xplora/1.0 (mathematics lesson references)'])
                    ->connectTimeout(2)->timeout(5)->get('https://html.duckduckgo.com/html/', [
                        'q' => $topic->title.' mathematics worked examples (site:openstax.org OR site:math.libretexts.org OR site:tutorial.math.lamar.edu)',
                    ]),
                $pool->as('wiki')->withHeaders(['User-Agent' => 'Xplora/1.0 (mathematics lesson references)'])
                    ->connectTimeout(2)->timeout(5)->get('https://en.wikipedia.org/w/api.php', [
                        'action' => 'query', 'format' => 'json', 'list' => 'search', 'srsearch' => $topic->title.' mathematics', 'srlimit' => 3,
                    ]),
            ]);
            $urls = [];
            $web = $responses['web'] ?? null;
            if ($web instanceof Response && $web->successful()) {
                foreach ((new DOMXPath($this->document($web->body())))->query('//a[contains(@class,"result__a")]') as $link) {
                    $url = $link->getAttribute('href');
                    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                    $url = $query['uddg'] ?? $url;
                    if (is_string($url) && $this->allowed($url)) {
                        $urls[] = $url;
                    }
                }
            }
            $wiki = $responses['wiki'] ?? null;
            if ($wiki instanceof Response && $wiki->successful()) {
                foreach ($wiki->json('query.search', []) as $item) {
                    if (is_string($item['title'] ?? null)) {
                        $urls[] = 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $item['title']));
                    }
                }
            }
            $urls = array_slice(array_values(array_unique($urls)), 0, 5);
            $pages = Http::pool(function (Pool $pool) use ($urls): array {
                $requests = [];
                foreach ($urls as $index => $url) {
                    $requests[] = $pool->as((string) $index)->withHeaders(['User-Agent' => 'Xplora/1.0 (mathematics lesson references)'])
                        ->withoutRedirecting()->connectTimeout(2)->timeout(6)->get($url);
                }

                return $requests;
            }, concurrency: 5);
            $sources = [];
            foreach ($urls as $index => $url) {
                $page = $pages[(string) $index] ?? null;
                if (! $page instanceof Response || ! $page->successful() || strlen($page->body()) > 2_000_000
                    || ! str_contains(strtolower($page->header('Content-Type') ?? ''), 'text/html')) {
                    continue;
                }
                $source = $this->extract($url, $page->body(), $keywords);
                if ($source !== null) {
                    $sources[] = $source;
                }
                if (count($sources) === 3) {
                    break;
                }
            }
            Cache::put($key, $sources, $sources === [] ? now()->addMinutes(10) : now()->addDays(7));

            return $sources;
        } catch (Throwable) {
            return [];
        }
    }

    private function allowed(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https' && in_array(parse_url($url, PHP_URL_HOST), self::HOSTS, true)
            && ! parse_url($url, PHP_URL_USER) && ! parse_url($url, PHP_URL_PASS)
            && in_array(parse_url($url, PHP_URL_PORT), [null, 443], true);
    }

    private function document(string $html): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document;
    }

    /** @param list<string> $keywords @return array{title: string, url: string, excerpt: string}|null */
    private function extract(string $url, string $html, array $keywords): ?array
    {
        $document = $this->document($html);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//script|//style|//nav|//footer|//header|//aside|//form') as $node) {
            $node->parentNode?->removeChild($node);
        }
        $title = trim($xpath->evaluate('string(//title)'));
        $root = $xpath->query('//*[@id="mw-content-text"]|//article|//main|//*[@id="mt-content-container"]')->item(0) ?? $document;
        $paragraphs = [];
        foreach ($xpath->query('.//p|.//li|.//h1|.//h2|.//h3', $root) as $node) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
            if (mb_strlen($text) >= 30 && ! preg_match('/cookies|privacy policy|subscribe|sign in|javascript|captcha/i', $text)
                && array_intersect($keywords, $this->keywords($text)) !== []) {
                $paragraphs[] = $text;
            }
        }
        $excerpt = mb_substr(implode("\n\n", array_slice($paragraphs, 0, 12)), 0, 3000);
        if (mb_strlen($excerpt) < 150 || count(array_intersect($keywords, $this->keywords($title.' '.$excerpt))) < min(2, count($keywords))
            || ! preg_match('/\b(mathematics|algebra|geometry|calculus|equations?|fractions?|polynomials?|probability|integers?|ratios?|derivatives?|vectors?|arithmetic|statistics|functions?|numbers?|angles?|triangles?)\b/i', $excerpt)) {
            return null;
        }

        return ['title' => mb_substr($title ?: basename($url), 0, 200), 'url' => $url, 'excerpt' => $excerpt];
    }

    /** @return list<string> */
    private function keywords(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['the', 'and', 'for', 'with', 'from', 'this', 'that', 'how', 'learn', 'lesson', 'topic', 'introduction', 'math', 'mathematics', 'solve', 'solving', 'using', 'about', 'basic', 'basics', 'grade'];

        return array_values(array_unique(array_map(fn (string $word): string => rtrim($word, 's'),
            array_filter($words, fn (string $word): bool => mb_strlen($word) > 2 && ! in_array($word, $stop, true)))));
    }
}
