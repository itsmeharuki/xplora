<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class ActivityPlayTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    private function makeActivity(): Activity
    {
        $topic = $this->makeTopic($this->makeTerm());

        return $topic->activities()->create([
            'title' => 'Starlight practice', 'type' => 'mixed', 'status' => 'published',
            'configuration' => ['rounds' => [
                ['prompt' => 'Restore 2 + 3.', 'type' => 'multiple_choice', 'options' => ['4', '5', '6'], 'answer' => '5', 'explanation' => '2 + 3 = 5.'],
                ['prompt' => 'A triangle has three sides.', 'type' => 'true_false', 'options' => ['True', 'False'], 'answer' => 'true', 'explanation' => 'A triangle has three sides.'],
                ['prompt' => 'Compute 4 + 3.', 'type' => 'arithmetic', 'options' => [5, 6, 7], 'answer' => 7, 'explanation' => '4 + 3 = 7.'],
                ['prompt' => 'Find 2 × 4.', 'type' => 'multiple_choice', 'options' => ['6', '8', '10'], 'answer' => '8', 'explanation' => '2 × 4 = 8.'],
            ]],
        ]);
    }

    public function test_instant_match_feedback_does_not_award_completion_or_expose_wrong_answer(): void
    {
        $activity = $this->makeActivity();
        $topic = $activity->topic;
        $this->actingAs($this->unlockTermsFor(User::factory()->create()));
        $url = route('activities.check', [$topic->term, $topic]);
        $payload = ['round' => 0, 'answer' => '4', 'revision' => $activity->playRevision()];

        $this->postJson($url, $payload)->assertOk()->assertExactJson(['correct' => false, 'explanation' => null]);
        $this->postJson($url, [...$payload, 'answer' => '5'])->assertOk()
            ->assertExactJson(['correct' => true, 'explanation' => '2 + 3 = 5.']);
        $this->postJson($url, [...$payload, 'round' => 1, 'answer' => 'True'])->assertOk()->assertJsonPath('correct', true);
        $this->postJson($url, [...$payload, 'round' => 2, 'answer' => '7'])->assertOk()->assertJsonPath('correct', true);
        $this->assertDatabaseCount('topic_progress', 0);
    }

    public function test_changed_games_and_invalid_rounds_are_rejected(): void
    {
        $activity = $this->makeActivity();
        $topic = $activity->topic;
        $this->actingAs($this->unlockTermsFor(User::factory()->create()));
        $url = route('activities.check', [$topic->term, $topic]);

        $this->postJson($url, ['round' => 0, 'answer' => '5', 'revision' => str_repeat('a', 64)])->assertConflict();
        $this->postJson($url, ['round' => 99, 'answer' => '5', 'revision' => $activity->playRevision()])->assertUnprocessable();
        $this->postJson($url, ['round' => -1, 'answer' => ['5'], 'revision' => 'old'])->assertUnprocessable()
            ->assertJsonValidationErrors(['round', 'answer', 'revision']);
        $this->assertDatabaseCount('topic_progress', 0);
    }

    public function test_guests_administrators_and_locked_students_cannot_check_matches(): void
    {
        $activity = $this->makeActivity();
        $topic = $activity->topic;
        $url = route('activities.check', [$topic->term, $topic]);
        $payload = ['round' => 0, 'answer' => '5', 'revision' => $activity->playRevision()];

        $this->postJson($url, $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->contentAdmin()->create())->postJson($url, $payload)->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson($url, $payload)->assertForbidden();
        $this->assertDatabaseCount('topic_progress', 0);
    }

    public function test_cross_term_requests_and_unpublished_games_are_rejected(): void
    {
        $activity = $this->makeActivity();
        $topic = $activity->topic;
        $other = $this->makeTerm();
        $this->actingAs($this->unlockTermsFor(User::factory()->create()));
        $payload = ['round' => 0, 'answer' => '5', 'revision' => $activity->playRevision()];

        $this->postJson(route('activities.check', [$other, $topic]), $payload)->assertNotFound();
        $activity->update(['status' => 'draft']);
        $this->postJson(route('activities.check', [$topic->term, $topic]), $payload)->assertNotFound();
    }

    public function test_topic_exposes_shuffled_board_tiles_without_per_round_answers(): void
    {
        $activity = $this->makeActivity();
        $topic = $activity->topic;
        $boards = $activity->memoryBoards();
        $this->assertSame([0, 1, 2], $boards[0]['round_indexes']);
        $this->assertEqualsCanonicalizing(['5', 'True', '7'], $boards[0]['tiles']);
        $this->assertSame(['round_indexes' => [3], 'tiles' => ['8']], $boards[1]);

        $this->actingAs($this->unlockTermsFor(User::factory()->create()))
            ->get(route('topics.show', [$topic->term, $topic]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('activity.boards', 2)
            ->where('activity.revision', $activity->playRevision())
            ->missing('activity.rounds.0.answer')->missing('activity.rounds.0.explanation'));
    }
}
