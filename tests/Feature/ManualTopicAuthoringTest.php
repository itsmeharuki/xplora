<?php

namespace Tests\Feature;

use App\Actions\GenerateTopicActivity;
use App\Actions\GenerateTopicEvaluation;
use App\Enums\ContentStatus;
use App\Jobs\GenerateLearningContent;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class ManualTopicAuthoringTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_admin_can_create_a_manual_draft_without_contacting_ai_or_dispatching_generation(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->contentAdmin()->create())->post('/admin/topics', [
            'term_id' => $this->makeTerm()->id, 'title' => 'Addition', 'short_description' => 'Add whole numbers.', 'authoring_mode' => 'manual',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('generation_id');
        $topic = Topic::sole();
        $this->assertTrue($topic->isManuallyAuthored());
        $this->assertSame(ContentStatus::Draft, $topic->status);
        $this->assertSame('manual', $topic->evaluations()->sole()->generator);
        $this->get('/admin/topics/'.$topic->id.'/edit')->assertOk()->assertInertia(fn (Assert $page) => $page->where('topic.authoring_mode', 'manual')->has('questions', 0));
        Bus::assertNotDispatched(GenerateLearningContent::class);
        Http::assertNothingSent();
    }

    public function test_complete_manual_topic_can_be_published_and_used_by_students(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $topic = $this->manualTopic();
        $this->saveLesson($topic);
        for ($index = 1; $index <= 10; $index++) {
            $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion($index))->assertSessionHasNoErrors();
        }
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(10))->assertSessionHasNoErrors();
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasNoErrors();
        $topic->refresh();
        $this->assertTrue($topic->isPublished());
        $this->assertNotNull($topic->publishedLesson());
        $this->assertSame(10, $topic->publishedEvaluation()->questions()->count());
        $this->assertCount(10, $topic->publishedActivity()->rounds());
        $this->assertCount(10, $topic->publishedActivity()->configuration['mini_games']['flashcards']);
        $this->assertSame(10, $topic->questions()->where('status', 'published')->count());
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->actingAs($student)->get('/learn/'.$topic->term->slug.'/'.$topic->slug)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('activity.flashcards', 10)->missing('activity.rounds.0.answer'));
        Bus::assertNotDispatched(GenerateLearningContent::class);
        Http::assertNothingSent();
    }

    public function test_manual_saves_and_force_generation_preserve_existing_questions_and_games(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $topic = $this->manualTopic();
        $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion(1))->assertSessionHasNoErrors();
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(1))->assertSessionHasNoErrors();
        $questionId = $topic->questions()->sole()->id;
        $game = $topic->activities()->sole();
        $configuration = $game->configuration;
        $this->saveLesson($topic);
        $this->put('/admin/topics/'.$topic->id, ['term_id' => $topic->term_id, 'title' => 'Addition practice',
            'short_description' => 'Practise addition.', 'estimated_minutes' => 10, 'order' => 1, 'status' => 'draft', 'background' => true])->assertSessionHasNoErrors();
        $this->put('/admin/topics/'.$topic->id.'/evaluation', ['title' => 'My quiz', 'passing_score' => 75, 'status' => 'draft', 'regenerate' => true, 'background' => true])->assertSessionHasNoErrors();
        $this->postJson('/generation/topics/'.$topic->id.'/evaluation')->assertUnprocessable();
        $this->post('/admin/topics/'.$topic->id.'/activity/generate')->assertStatus(409);
        app(GenerateTopicEvaluation::class)->handle($topic->fresh(), force: true);
        app(GenerateTopicActivity::class)->handle($topic->fresh(), force: true);
        $this->assertSame($questionId, $topic->questions()->sole()->id);
        $this->assertSame($configuration, $game->fresh()->configuration);
        Bus::assertNotDispatched(GenerateLearningContent::class);
        Http::assertNothingSent();
    }

    public function test_incomplete_manual_topic_cannot_be_published_or_publish_through_a_details_save(): void
    {
        $topic = $this->manualTopic();
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
        $this->put('/admin/topics/'.$topic->id, ['term_id' => $topic->term_id, 'title' => $topic->title,
            'estimated_minutes' => 10, 'order' => 1, 'status' => 'published'])->assertSessionHasErrors('status');
        $this->assertSame(ContentStatus::Draft, $topic->fresh()->status);
    }

    public function test_manual_questions_require_four_unique_choices_one_answer_and_an_explanation(): void
    {
        $topic = $this->manualTopic();
        $question = [...$this->numericQuestion(1), 'type' => 'multiple_choice', 'correct_answer' => null,
            'choices' => [['label' => '2', 'is_correct' => false], ['label' => '3', 'is_correct' => true], ['label' => '4', 'is_correct' => false], ['label' => '5', 'is_correct' => false]]];
        $invalid = $question;
        $invalid['choices'][0]['is_correct'] = true;
        $this->post('/admin/topics/'.$topic->id.'/questions', $invalid)->assertSessionHasErrors('choices');
        $invalid = $question;
        $invalid['choices'][0]['label'] = '3';
        $this->post('/admin/topics/'.$topic->id.'/questions', $invalid)->assertSessionHasErrors('choices.0.label');
        $invalid = $question;
        $invalid['explanation'] = '';
        $this->post('/admin/topics/'.$topic->id.'/questions', $invalid)->assertSessionHasErrors('explanation');
        $this->assertDatabaseCount('questions', 0);
        $this->post('/admin/topics/'.$topic->id.'/questions', $question)->assertSessionHasNoErrors();
        $saved = $topic->questions()->sole();
        $this->assertSame(1, $saved->choices()->where('is_correct', true)->count());
        $this->put('/admin/questions/'.$saved->id, [...$question, 'prompt' => 'What is 2 + 1?'])->assertSessionHasNoErrors();
        $this->assertSame('What is 2 + 1?', $saved->fresh()->prompt);
        $this->put('/admin/questions/'.$saved->id, [...$this->numericQuestion(1), 'prompt' => 'What is 2 + 1?', 'points' => 2])->assertSessionHasNoErrors();
        $this->assertSame(0, $saved->choices()->count());
        $this->assertSame(2, $topic->evaluations()->sole()->evaluationQuestions()->sole()->points);
        $this->delete('/admin/questions/'.$saved->id)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_manual_quiz_is_capped_at_twenty_questions_and_duplicate_prompts_are_rejected(): void
    {
        $topic = $this->manualTopic();
        for ($index = 1; $index <= 20; $index++) {
            $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion($index))->assertSessionHasNoErrors();
        }
        $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion(21))->assertSessionHasErrors('prompt');
        $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion(1))->assertSessionHasErrors('prompt');
        $this->assertSame(20, $topic->questions()->count());
    }

    public function test_manual_game_draft_can_save_flashcards_before_matching_pairs_are_entered(): void
    {
        $topic = $this->manualTopic();
        $games = $this->games(1);
        $games['matching_game'] = [];
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $games)->assertSessionHasNoErrors();
        $this->assertCount(1, $topic->activities()->sole()->configuration['mini_games']['flashcards']);
        $this->assertSame([], $topic->activities()->sole()->rounds());
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasErrors('status');
    }

    public function test_invalid_game_pairs_and_game_sets_over_twenty_preserve_saved_games(): void
    {
        $topic = $this->manualTopic();
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(1))->assertSessionHasNoErrors();
        $original = $topic->activities()->sole()->configuration;
        $invalid = $this->games(10);
        $invalid['matching_game'][1]['match'] = $invalid['matching_game'][0]['match'];
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $invalid)->assertSessionHasErrors('matching_game.0.match');
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(21))->assertSessionHasErrors(['flashcards', 'matching_game']);
        $this->assertSame($original, $topic->activities()->sole()->configuration);
    }

    public function test_published_manual_content_cannot_be_reduced_below_the_required_counts(): void
    {
        $topic = $this->manualTopic();
        $this->saveLesson($topic);
        $evaluation = $topic->evaluations()->sole();
        for ($index = 1; $index <= 10; $index++) {
            $question = $this->makeNumericQuestion($topic, (string) ($index + 2), [
                'prompt' => 'Calculate '.$index.' + 2.', 'explanation' => 'Add two to get '.($index + 2).'.',
            ]);
            $question->update(['explanation' => 'Add two to get '.($index + 2).'.']);
            $this->attachQuestion($evaluation, $question, $index);
        }
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(10))->assertSessionHasNoErrors();
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'published'])->assertSessionHasNoErrors();
        $this->delete('/admin/questions/'.$question->id)->assertSessionHasErrors('question');
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(1))->assertSessionHasErrors(['flashcards', 'matching_game']);
        $this->put('/admin/topics/'.$topic->id.'/lesson', ['title' => 'Addition', 'status' => 'draft', 'sections' => []])->assertSessionHasErrors('sections');
        $this->assertSame(10, $topic->questions()->count());
        $this->assertCount(10, $topic->activities()->sole()->rounds());
        $this->assertSame(ContentStatus::Published, $topic->fresh()->status);
        $this->patch('/admin/topics/'.$topic->id.'/status', ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->delete('/admin/questions/'.$question->id)->assertSessionHasNoErrors();
        $this->assertSame(9, $topic->questions()->count());
    }

    public function test_students_cannot_write_manual_questions_or_games_and_ai_topics_are_protected(): void
    {
        $topic = $this->manualTopic();
        $this->actingAs(User::factory()->create());
        $this->post('/admin/topics/'.$topic->id.'/questions', $this->numericQuestion(1))->assertForbidden();
        $this->put('/admin/topics/'.$topic->id.'/activity/manual', $this->games(1))->assertForbidden();
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->actingAs(User::factory()->contentAdmin()->create());
        $aiTopic = $this->makeTopic($this->makeTerm());
        $this->put('/admin/topics/'.$aiTopic->id.'/activity/manual', $this->games(10))->assertStatus(409);
    }

    private function manualTopic(): Topic
    {
        $this->actingAs(User::factory()->contentAdmin()->create());
        $topic = $this->makeTopic($this->makeTerm(), ['title' => 'Addition', 'status' => 'draft', 'authoring_mode' => 'manual']);
        $this->makeEvaluation($topic, ['status' => 'draft', 'generator' => 'manual']);

        return $topic;
    }

    private function saveLesson(Topic $topic): void
    {
        $this->put('/admin/topics/'.$topic->id.'/lesson', ['title' => 'Adding whole numbers', 'status' => 'draft',
            'sections' => [['title' => 'Worked example', 'body' => 'To add 1 and 2, count two steps after 1. Thus 1 + 2 = 3.']],
            'background' => true, 'auto_video' => true])->assertSessionHasNoErrors();
    }

    /** @return array<string, mixed> */
    private function numericQuestion(int $index): array
    {
        return ['type' => 'numeric', 'prompt' => 'Calculate '.$index.' + 2.', 'correct_answer' => (string) ($index + 2),
            'explanation' => 'Count two more to obtain '.($index + 2).'.', 'points' => 1, 'status' => 'draft', 'in_evaluation' => true];
    }

    /** @return array<string, mixed> */
    private function games(int $count): array
    {
        return ['title' => 'Addition challenge',
            'flashcards' => array_map(fn (int $index): array => ['term' => $index.' + 2', 'definition' => (string) ($index + 2), 'hint' => 'Add two.'], range(1, $count)),
            'matching_game' => array_map(fn (int $index): array => ['item' => $index.' + 3', 'match' => (string) ($index + 3)], range(1, $count))];
    }
}
