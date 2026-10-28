<?php

namespace Tests\Feature;

use App\Jobs\GenerateLearningContent;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\VerifiedMathModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class VerifiedMathModuleTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    #[TestWith(['algebra', 'basics of algebra', ['7x', 'x = 6', '71']])]
    #[TestWith(['Algebra', 'advance topic of algebra', ['(x + 2)(x + 5)', 'x = 3 or x = 6', 'x + 4']])]
    #[TestWith(['addition', 'basics of addition', ['9', '3.27', '1171']])]
    #[TestWith(['addition', 'advance topic of additon', ['9', '3.27', '7/3']])]
    #[TestWith(['division', 'basics of division', ['-2', '0.3', '4']])]
    #[TestWith(['divide', 'advance topic in divide', ['-2', '0.3', '7/3']])]
    #[TestWith(['division', 'advance topic in divition', ['-2', '0.3', '7/3']])]
    public function test_supported_modules_have_checked_answers_and_unique_complete_games(string $title, string $description, array $answers): void
    {
        Http::preventStrayRequests();
        $topic = $this->makeTopic($this->makeTerm(), ['title' => $title, 'short_description' => $description]);
        $module = app(VerifiedMathModule::class)->handle($topic, 20, 10);

        $this->assertNotNull($module);
        $this->assertCount(20, $module['questions']);
        foreach ($answers as $index => $answer) {
            $question = $module['questions'][$index];
            $this->assertSame($answer, $question['choices'][$question['answer']]);
        }
        foreach ($module['questions'] as $question) {
            $this->assertCount(4, array_unique($question['choices']));
            $this->assertNotEmpty($question['explanation']);
        }
        $this->assertCount(20, array_unique(array_column($module['questions'], 'prompt')));
        $this->assertCount(10, $module['module']['mini_games']['flashcards']);
        $this->assertCount(10, array_unique(array_column($module['module']['mini_games']['matching_game'], 'match')));
        foreach ($module['module']['mini_games']['flashcards'] as $card) {
            preg_match_all('/-?\d+(?:\.\d+)?/', $card['term'], $numbers);
            foreach ($numbers[0] as $number) {
                $this->assertLessThan(200, abs((float) $number), 'Game cards should use quick mental-math values.');
            }
        }
        $longGame = app(VerifiedMathModule::class)->handle($topic, 20, 20);
        $this->assertNotNull($longGame);
        $this->assertCount(20, array_unique(array_column($longGame['module']['mini_games']['matching_game'], 'match')));
        Http::assertNothingSent();
    }

    #[TestWith(['algebra', 'basics of algebra'])]
    #[TestWith(['Algebra', 'advance topic of algebra'])]
    #[TestWith(['addition', 'advance topic of additon'])]
    #[TestWith(['divide', 'advance topic in divide'])]
    #[TestWith(['division', 'advance topic in divition'])]
    #[TestWith(['division', 'basics of division'])]
    public function test_job_completes_and_publishes_without_any_provider_requests(string $title, string $description): void
    {
        Cache::flush();
        Http::preventStrayRequests();
        config(['xplora.ai.pipeline' => true, 'xplora.ai.enabled' => true, 'xplora.ai.nvidia.api_key' => 'fake-key',
            'xplora.ai.research.enabled' => false, 'xplora.evaluation.questions_per_topic' => 20]);
        $topic = $this->makeTopic($this->makeTerm(), ['title' => $title, 'short_description' => $description, 'status' => 'draft']);
        $admin = User::factory()->contentAdmin()->create();

        app()->call([new GenerateLearningContent('verified-test', $admin->id, 'topic', $topic->id, ['auto_publish' => true]), 'handle']);

        $this->assertSame('completed', Cache::get('generation:verified-test')['status']);
        $this->assertDatabaseHas('topics', ['id' => $topic->id, 'status' => 'published']);
        $this->assertCount(3, $topic->fresh()->lesson->sections);
        $this->assertSame(20, $topic->fresh()->publishedEvaluation()->questions()->count());
        $this->assertSame('verified_math', $topic->fresh()->publishedActivity()->configuration['generator']);
        Http::assertNothingSent();
    }

    #[TestWith(['World history', 'basics of history'])]
    #[TestWith(['Algebra', 'basics of algebra and history'])]
    #[TestWith(['Algebra', 'basics of algebra 生物学'])]
    #[TestWith(['Algebra', 'advanced abstract algebra'])]
    #[TestWith(['division', 'advanced polynomial division'])]
    #[TestWith(['division', 'basics of division and history'])]
    #[TestWith(['division', 'basics of algebra'])]
    #[TestWith(['Algebra', 'basics of division'])]
    public function test_unknown_or_non_math_requirements_do_not_receive_unrelated_template_content(string $title, string $description): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['title' => $title, 'short_description' => $description]);

        $this->assertNull(app(VerifiedMathModule::class)->handle($topic, 20, 10));
        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_manual_and_document_topics_never_use_the_verified_template(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Algebra', 'short_description' => 'basics of algebra', 'authoring_mode' => 'manual']);
        $this->assertNull(app(VerifiedMathModule::class)->handle($topic, 20, 10));
        $topic->update(['authoring_mode' => 'ai', 'document' => ['source_input' => ['title' => 'Algebra']]]);
        $this->assertNull(app(VerifiedMathModule::class)->handle($topic, 20, 10));
    }

    public function test_overview_retry_recovers_a_failed_division_topic_and_students_can_access_complete_content(): void
    {
        Http::preventStrayRequests();
        Bus::fake([GenerateLearningContent::class]);
        config(['xplora.ai.pipeline' => true, 'xplora.ai.enabled' => true, 'xplora.ai.nvidia.api_key' => 'unavailable-provider',
            'xplora.ai.research.enabled' => false]);
        $term = $this->makeTerm();
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin)->post('/admin/topics', ['term_id' => $term->id, 'title' => 'division',
            'short_description' => 'advance topic in divition'])->assertRedirect()->assertSessionHasNoErrors();
        $topic = Topic::sole();
        $original = Bus::dispatched(GenerateLearningContent::class)->sole();
        Cache::put('generation:'.$original->generationId, ['status' => 'failed', 'user_id' => $admin->id], 60);

        $this->put('/admin/topics/'.$topic->id, ['term_id' => $term->id, 'title' => $topic->title,
            'short_description' => $topic->short_description, 'estimated_minutes' => 10, 'order' => 0,
            'status' => 'draft', 'background' => true])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('generation_id');
        $retry = Bus::dispatched(GenerateLearningContent::class)->last();
        $this->assertNotSame($original->generationId, $retry->generationId);
        app()->call([$retry, 'handle']);

        $this->assertSame('completed', Cache::get('generation:'.$retry->generationId)['status']);
        $topic->refresh();
        $this->assertTrue($topic->isPublished());
        $this->assertNotNull($topic->publishedLesson());
        $this->assertSame(20, $topic->publishedEvaluation()->questions()->count());
        $this->assertCount(10, $topic->publishedActivity()->rounds());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$term->slug.'/'.$topic->slug)->assertOk();
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 2);
        Http::assertNothingSent();
    }
}
