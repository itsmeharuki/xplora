<?php

namespace Tests\Feature;

use App\Actions\SubmitActivity;
use App\Jobs\GenerateLearningContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class QuizPrerequisiteTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_quiz_get_submit_and_both_generation_routes_block_unfinished_lesson_or_game(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $topic = $this->makeTopic($this->makeTerm());
        $this->makePublishedLesson($topic);
        $quiz = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($quiz, $question);
        $activity = $topic->activities()->create(['title' => 'Practice', 'type' => 'mixed', 'status' => 'published', 'configuration' => [
            'rounds' => [['type' => 'arithmetic', 'prompt' => '1 + 2', 'answer' => 3]], 'passing_percentage' => 60,
        ]]);
        $student = $this->unlockTermsFor($this->makeStudent());
        $other = $this->unlockTermsFor($this->makeStudent());
        $other->topicProgress()->create(['topic_id' => $topic->id, 'lesson_viewed_at' => now(), 'activity_completed_at' => now()]);
        $this->actingAs($student);
        $url = '/learn/'.$topic->term->slug.'/'.$topic->slug.'/evaluation';
        $payload = ['answers' => [(string) $question->id => '3']];

        foreach ([[], ['lesson_viewed_at' => now()], ['activity_completed_at' => now()]] as $facts) {
            $student->topicProgress()->delete();
            if ($facts !== []) {
                $student->topicProgress()->create(['topic_id' => $topic->id, ...$facts]);
            }
            $this->get($url)->assertForbidden();
            $this->post($url, $payload)->assertForbidden();
            $this->post($url.'/generate')->assertForbidden();
            $this->postJson('/generation/topics/'.$topic->id.'/evaluation')->assertForbidden();
            $this->assertDatabaseCount('evaluation_attempts', 0);
        }
        $student->topicProgress()->delete();
        $student->topicProgress()->create(['topic_id' => $topic->id, 'lesson_viewed_at' => now()]);
        app(SubmitActivity::class)->handle($student, $activity, [0 => '0']);
        $this->get($url)->assertForbidden();
        app(SubmitActivity::class)->handle($student, $activity, [0 => '3']);
        $this->get($url)->assertOk();
        $this->post($url, $payload)->assertRedirect();
        $this->assertDatabaseCount('evaluation_attempts', 1);
        $this->get($url)->assertOk();
        Bus::assertNotDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind !== 'exam');
        Http::assertNothingSent();
    }

    public function test_missing_optional_modules_do_not_permanently_lock_an_existing_quiz(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $quiz = $this->makeEvaluation($topic);
        $this->attachQuestion($quiz, $this->makeNumericQuestion($topic, '3'));
        $this->actingAs($this->unlockTermsFor($this->makeStudent()));

        $this->get('/learn/'.$topic->term->slug.'/'.$topic->slug.'/evaluation')->assertOk();
    }
}
