<?php

namespace Tests\Feature;

use App\Actions\GenerateTermAssessment;
use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\SourceQuestionGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class SourceModuleLearningTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('xplora.ai.pipeline', false);
    }

    public function test_large_module_becomes_one_complete_lesson_with_source_questions_and_games_without_ai_requests(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        Http::preventStrayRequests();
        config()->set(['xplora.documents.use_ai' => false, 'xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'must-not-be-used', 'xplora.youtube.enabled' => false]);
        $text = implode("\n\n", array_map(fn (int $number): string => 'Algebra example '.$number.': '.$number.' + 4 = '.($number + 4).'. An equation relates numerical expressions and helps describe mathematical relationships. '.str_repeat('The lesson explains numerical operations and their algebraic meanings. ', 10), range(1, 80)));
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $term->id, 'document' => UploadedFile::fake()->createWithContent('Algebra.txt', $text),
        ])->assertRedirect();
        $topic = Topic::sole();
        $url = '/admin/topics/'.$topic->id.'/document/sync';
        $this->postJson($url)->assertOk()->assertJsonPath('progress', 20);
        $this->assertDatabaseCount('topics', 1);
        $this->assertSame(rtrim($text), $topic->fresh()->lesson->sections()->orderBy('order')->pluck('body')->implode(''));
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('categories.0.quiz_ready', true)->assertJsonPath('categories.0.game_ready', true);
        $topic->refresh();
        $this->assertTrue($topic->isPublished());
        $this->assertSame('source', $topic->publishedEvaluation()->generator);
        $this->assertLessThanOrEqual(50, $topic->publishedEvaluation()->questions()->count());
        $this->assertGreaterThan(0, count($topic->publishedActivity()->rounds()));
        $this->get('/admin/topics')->assertInertia(fn (AssertableInertia $page) => $page->where('topics.0.questions', $topic->publishedEvaluation()->questions()->count()));
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->prepareQuizFor($student, $topic);
        $this->actingAs($student)->get('/learn/'.$term->slug.'/'.$topic->slug.'/evaluation')->assertOk()->assertDontSee('correct_answer', false);
        $assessment = app(GenerateTermAssessment::class)->handle($term);
        $this->assertNotNull($assessment);
        $this->assertSame('source', $assessment->generator);
        Http::assertNothingSent();
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
    }

    public function test_generated_questions_use_module_passages_and_reject_incorrect_arithmetic_examples(): void
    {
        $topic = $this->makeTopic($this->makeTerm(), ['document' => ['status' => 'ready']]);
        $lesson = $this->makePublishedLesson($topic);
        $lesson->sections()->delete();
        $lesson->sections()->create(['body' => 'A polynomial combines mathematical terms with integer powers. The equation describes numerical relationships between expressions. Worked examples: 3 + 4 = 7. Incorrect example: 3 + 4 = 9. Division error: 4 / 0 = 0.', 'order' => 0]);
        $questions = app(SourceQuestionGenerator::class)->generate($topic, 50);
        $this->assertNotEmpty($questions);
        $prompts = array_column($questions, 'prompt');
        $this->assertSame(count($prompts), count(array_unique($prompts)));
        $numeric = array_values(array_filter($questions, fn (array $question): bool => $question['type'] === 'numeric'));
        $this->assertCount(1, $numeric);
        $this->assertSame('7', $numeric[0]['answer']);
        foreach (array_filter($questions, fn (array $question): bool => $question['type'] === 'multiple_choice') as $question) {
            $this->assertStringContainsString($question['choices'][$question['answer']], $question['explanation']);
        }
    }

    public function test_video_search_happens_after_publication_and_uses_a_related_video_without_ai(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        config()->set(['xplora.documents.use_ai' => false, 'xplora.youtube.enabled' => true]);
        Http::preventStrayRequests();
        $data = ['videoRenderer' => ['videoId' => 'algebra1234', 'title' => ['runs' => [['text' => 'Algebra mathematics explained']]], 'lengthText' => ['simpleText' => '5:00']]];
        Http::fake(['www.youtube.com/results*' => Http::response('<script>var ytInitialData = '.json_encode($data).';</script>')]);
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'document' => UploadedFile::fake()->createWithContent('Algebra.txt', 'An equation relates numerical expressions and helps describe algebraic relationships. Worked example: 3 + 4 = 7.'),
        ])->assertRedirect();
        $topic = Topic::sole();
        $url = '/admin/topics/'.$topic->id.'/document/sync';
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('video_status', 'pending');
        $this->assertTrue($topic->fresh()->isPublished());
        Http::assertNothingSent();
        $this->postJson($url)->assertOk()->assertJsonPath('video_status', 'ready');
        $this->assertSame('algebra1234', $topic->fresh()->lesson->videos()->sole()->external_id);
        Http::assertSentCount(1);
    }

    public function test_unpublished_legacy_categories_are_consolidated_without_losing_lesson_text(): void
    {
        Storage::fake('local');
        Http::preventStrayRequests();
        config()->set(['xplora.documents.use_ai' => false, 'xplora.youtube.enabled' => false]);
        $term = $this->makeTerm();
        $root = $this->makeTopic($term, ['status' => 'draft', 'document' => ['path' => 'algebra.pdf', 'status' => 'ready', 'auto_publish' => true, 'category_index' => 0]]);
        $root->update(['document' => [...$root->document, 'source_topic_id' => $root->id]]);
        $child = $this->makeTopic($term, ['status' => 'draft', 'document' => ['path' => 'algebra.pdf', 'status' => 'ready', 'source_topic_id' => $root->id, 'category_index' => 1]]);
        foreach ([$root, $child] as $index => $topic) {
            $lesson = $this->makePublishedLesson($topic);
            $lesson->update(['status' => 'draft']);
            $lesson->sections()->delete();
            $lesson->sections()->create(['body' => $index === 0 ? 'Polynomials combine mathematical terms and integer powers. ' : 'Equations describe numerical relationships between expressions. Worked example: 3 + 4 = 7.', 'order' => 0]);
        }
        $this->actingAs(User::factory()->contentAdmin()->create())->postJson('/admin/topics/'.$root->id.'/document/sync')
            ->assertOk()->assertJsonPath('status', 'completed');
        $this->assertSame(1, Topic::published()->count());
        $this->assertSame('archived', $child->fresh()->status->value);
        $this->assertSame('Polynomials combine mathematical terms and integer powers. Equations describe numerical relationships between expressions. Worked example: 3 + 4 = 7.', $root->fresh()->lesson->sections()->orderBy('order')->pluck('body')->implode(''));
        $this->assertNotEmpty(Storage::disk('local')->files('module-backups/'.$root->id));
        Http::assertNothingSent();
    }
}
