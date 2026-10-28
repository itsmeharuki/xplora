<?php

namespace Tests\Feature;

use App\Services\Ai\MathTopicResearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class MathTopicResearchTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xplora.ai.research.enabled' => true]);
        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_scrapes_relevant_math_pages_removes_navigation_and_caches_the_references(): void
    {
        Http::fake([
            'html.duckduckgo.com/*' => Http::response('<a class="result__a" href="https://math.libretexts.org/Algebra/Linear_equations">Textbook</a>'),
            'en.wikipedia.org/w/api.php*' => Http::response(['query' => ['search' => []]]),
            'math.libretexts.org/*' => Http::response($this->article(), 200, ['Content-Type' => 'text/html']),
        ]);
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Linear equations']);
        $research = app(MathTopicResearch::class);
        $sources = $research->handle($topic);

        $this->assertCount(1, $sources);
        $this->assertSame('https://math.libretexts.org/Algebra/Linear_equations', $sources[0]['url']);
        $this->assertStringContainsString('x + 3 = 8', $sources[0]['excerpt']);
        $this->assertStringNotContainsString('navigation-only', $sources[0]['excerpt']);
        $this->assertStringNotContainsString('malicious-script', $sources[0]['excerpt']);
        $this->assertSame($sources, $research->handle($topic));
        Http::assertSentCount(3);
    }

    public function test_uses_wikipedia_when_search_is_unavailable_and_rejects_irrelevant_pages(): void
    {
        Http::fake([
            'html.duckduckgo.com/*' => Http::response([], 503),
            'en.wikipedia.org/w/api.php*' => Http::response(['query' => ['search' => [['title' => 'Linear equation'], ['title' => 'Music video']]]]),
            'en.wikipedia.org/wiki/Linear_equation' => Http::response($this->article(), 200, ['Content-Type' => 'text/html']),
            'en.wikipedia.org/wiki/Music_video' => Http::response('<title>Music video</title><main><p>'.str_repeat('An unrelated musical performance. ', 20).'</p></main>', 200, ['Content-Type' => 'text/html']),
        ]);
        $sources = app(MathTopicResearch::class)->handle($this->makeTopic($this->makeTerm(), ['title' => 'Linear equations']));

        $this->assertCount(1, $sources);
        $this->assertSame('https://en.wikipedia.org/wiki/Linear_equation', $sources[0]['url']);
    }

    public function test_never_fetches_private_untrusted_or_redirected_source_urls(): void
    {
        Http::fake([
            'html.duckduckgo.com/*' => Http::response('<a class="result__a" href="http://127.0.0.1/private">Local</a><a class="result__a" href="https://math.libretexts.org.attacker.test/page">Spoof</a><a class="result__a" href="https://math.libretexts.org:8443/page">Port</a><a class="result__a" href="https://math.libretexts.org/redirect">Redirect</a>'),
            'en.wikipedia.org/w/api.php*' => Http::response(['query' => ['search' => []]]),
            'math.libretexts.org/redirect' => Http::response('', 302, ['Location' => 'http://127.0.0.1/private']),
        ]);
        $this->assertSame([], app(MathTopicResearch::class)->handle($this->makeTopic($this->makeTerm(), ['title' => 'Linear equations'])));
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '127.0.0.1') || str_contains($request->url(), 'attacker.test') || str_contains($request->url(), '8443'));
    }

    public function test_web_outages_do_not_block_generation_or_invent_references(): void
    {
        Http::fake(['html.duckduckgo.com/*' => Http::response([], 503), 'en.wikipedia.org/w/api.php*' => Http::response([], 503)]);
        $this->assertSame([], app(MathTopicResearch::class)->handle($this->makeTopic($this->makeTerm(), ['title' => 'Linear equations'])));
    }

    private function article(): string
    {
        return '<html><head><title>Linear equations - Mathematics</title><script>malicious-script</script></head><body><nav>navigation-only Linear equations</nav><main><h1>Linear equations</h1><p>A linear equation is an algebraic equation in which each variable has exponent one. To solve linear equations, apply the same operation to both sides to keep the equation balanced. For example, x + 3 = 8 has solution x = 5 after subtracting three from both sides.</p></main></body></html>';
    }
}
