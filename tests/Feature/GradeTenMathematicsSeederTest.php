<?php

namespace Tests\Feature;

use App\Actions\ValidateManualTopic;
use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Jobs\GenerateLearningContent;
use App\Models\Term;
use App\Models\Topic;
use App\Models\User;
use App\Support\AnswerGrader;
use Database\Seeders\GradeTenMathematicsContent;
use Database\Seeders\GradeTenMathematicsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class GradeTenMathematicsSeederTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_complete_curriculum_is_published_aligned_and_safe_to_seed_again(): void
    {
        Bus::fake();
        Http::preventStrayRequests();
        $admin = User::factory()->create(['username' => 'admin', 'role' => Role::SystemAdmin]);
        $original = $admin->refresh()->getRawOriginal();

        $this->seed(GradeTenMathematicsSeeder::class);

        foreach (['terms' => 3, 'topics' => 60, 'lessons' => 60, 'lesson_sections' => 360, 'evaluations' => 60,
            'questions' => 1200, 'question_choices' => 4800, 'activities' => 60, 'assessments' => 0, 'users' => 1] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertSame($original, $admin->fresh()->getRawOriginal());
        foreach (Term::orderBy('order')->get() as $term) {
            $this->assertCount(20, $term->topics);
            $this->assertSame(ContentStatus::Published, $term->status);
        }
        foreach (Topic::with(['lesson.sections', 'activities', 'evaluations.questions.choices'])->get() as $topic) {
            app(ValidateManualTopic::class)->handle($topic);
            $this->assertSame(ContentStatus::Published, $topic->status);
            $this->assertTrue($topic->isManuallyAuthored());
            $this->assertCount(6, $topic->lesson->sections);
            $this->assertStringContainsString('Curriculum alignment:', $topic->lesson->sections->first()->body);
            $this->assertGreaterThan(2500, mb_strlen($topic->lesson->sections->pluck('body')->implode("\n")));
            $this->assertCount(20, $topic->publishedEvaluation()->questions);
            $this->assertCount(10, $topic->publishedActivity()->rounds());
            $this->assertSame($topic->term->order, $topic->publishedActivity()->configuration['curriculum_term']);
            foreach ($topic->publishedEvaluation()->questions as $question) {
                $correct = $question->choices->firstWhere('is_correct', true);
                $wrong = $question->choices->firstWhere('is_correct', false);
                $this->assertTrue(AnswerGrader::isCorrect($question, (string) $correct->id));
                $this->assertFalse(AnswerGrader::isCorrect($question, (string) $wrong->id));
            }
        }
        $ids = Topic::pluck('id')->all();
        $lesson = Topic::first()->lesson;
        $lesson->update(['introduction' => 'An adviser has refined this introduction.']);

        $this->seed(GradeTenMathematicsSeeder::class);

        $this->assertSame($ids, Topic::pluck('id')->all());
        $this->assertSame('An adviser has refined this introduction.', $lesson->fresh()->introduction);
        $this->assertDatabaseCount('questions', 1200);
        $this->assertDatabaseCount('activities', 60);
        $this->assertSame($original, $admin->fresh()->getRawOriginal());
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_every_seeded_topic_works_with_existing_student_lessons_and_server_game_grading(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        Http::preventStrayRequests();
        $this->seed(GradeTenMathematicsSeeder::class);
        $this->actingAs($this->unlockTermsFor(User::factory()->create()));

        foreach (Topic::with('term')->orderBy('id')->get() as $topic) {
            $this->travel(61)->seconds();
            $activity = $topic->publishedActivity();
            $round = $activity->rounds()[0];
            $this->get(route('topics.show', [$topic->term, $topic]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Learning/Topic')
                    ->where('topic.title', $topic->title)->has('lesson.sections', 6)
                    ->has('activity.rounds', 10)->has('activity.flashcards', 10)
                    ->missing('activity.rounds.0.answer'));
            $url = route('activities.check', [$topic->term, $topic]);
            $payload = ['round' => 0, 'revision' => $activity->playRevision(), 'answer' => $round['answer']];
            $this->postJson($url, $payload)->assertOk()->assertJsonPath('correct', true);
            $wrong = collect($round['options'])->first(fn (string $option): bool => $option !== $round['answer']);
            $this->postJson($url, [...$payload, 'answer' => $wrong])->assertOk()->assertExactJson(['correct' => false, 'explanation' => null]);
            $quizUrl = route('evaluations.show', [$topic->term, $topic]);
            $this->get($quizUrl)->assertForbidden();
            $this->post(route('topics.lesson-viewed', [$topic->term, $topic]))->assertRedirect();
            $this->get($quizUrl)->assertForbidden();
            $answers = collect($activity->rounds())->mapWithKeys(fn (array $item, int $index): array => [$index => $item['answer']])->all();
            $this->postJson(route('activities.submit', [$topic->term, $topic]), ['answers' => $answers])
                ->assertOk()->assertJsonPath('result.completed', true)->assertJsonPath('topic_completed', false);
            $this->get($quizUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('questions', 20)->missing('questions.0.correct_answer')->missing('questions.0.choices.0.is_correct'));
            $quizAnswers = $topic->publishedEvaluation()->questions()->with('choices')->get()
                ->mapWithKeys(fn ($question): array => [$question->id => (string) $question->choices->firstWhere('is_correct', true)->id])->all();
            $this->post(route('evaluations.submit', [$topic->term, $topic]), ['answers' => $quizAnswers])->assertRedirect();
            $this->assertDatabaseHas('topic_progress', ['user_id' => auth()->id(), 'topic_id' => $topic->id, 'best_score' => 100]);
        }
        $this->assertDatabaseCount('topic_progress', 60);
        $this->assertDatabaseCount('evaluation_attempts', 60);
        $this->assertDatabaseCount('evaluation_answers', 1200);
        $this->travelBack();
        Http::assertNothingSent();
        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'exam');
    }

    public function test_exercise_banks_have_unique_questions_four_valid_options_and_editable_discovery_cards(): void
    {
        $seeder = new GradeTenMathematicsSeeder;
        foreach ($seeder->curriculum() as $modules) {
            foreach ($modules as $module) {
                $prompts = $matches = [];
                foreach (range(0, 35) as $number) {
                    $exercise = $seeder->exercise($module['key'], $number);
                    $this->assertCount(4, array_unique($exercise['options']), $module['key']);
                    $this->assertContains($exercise['answer'], $exercise['options']);
                    $this->assertGreaterThan(40, mb_strlen($exercise['explanation']));
                    $prompts[] = $exercise['prompt'];
                    if ($number >= 21 && $number <= 30) {
                        $this->assertLessThanOrEqual(200, mb_strlen($exercise['prompt']), $module['key']);
                        $this->assertLessThanOrEqual(1000, mb_strlen($exercise['explanation']));
                        $matches[] = $exercise['explanation'];
                    }
                }
                $this->assertCount(36, array_unique($prompts), $module['key']);
                $this->assertCount(10, array_unique($matches), $module['key']);
            }
        }
    }

    public function test_calculated_answers_match_known_independent_examples_from_every_topic(): void
    {
        $expected = [
            'sine-side' => '2.57', 'sine-ambiguous' => '0 triangles', 'cosine-side' => '4.36', 'cosine-angle' => '36.87',
            'coordinates' => 'Quadrant I', 'translation' => '(0, 1)', 'reflection' => '(2, -6)', 'rotation' => '(-5, 2)',
            'bearings' => '8.21', 'quadratic-sign' => 'Positive', 'quadratic-interval' => '(2, 7)', 'quadratic-model' => '2',
            'quadratic-region' => 'Not in the solution', 'linear-region' => 'Included in the solution',
            'absolute-equation' => '{−3, 7}', 'absolute-inequality' => '(−2, 6)', 'position' => '10', 'plots' => '13',
            'outliers' => '8', 'percentile-rank' => '13', 'rational-power' => '4', 'radical-simplify' => '2√2',
            'radical-add' => '7√5', 'radical-product' => '18√2', 'rationalize' => '2√2', 'discriminant' => '0',
            'root-nature' => 'Two distinct rational real roots', 'quadratic-table' => '2', 'quadratic-graph' => '3',
            'quadratic-zeros' => '2', 'biquadratic' => '{−2, −1, 1, 2}', 'quadratic-application' => '45',
            'radical-linear' => '-1', 'radical-extraneous' => '5', 'circle-expand' => '-17', 'circle-center' => '4',
            'circle-graph' => 'Inside', 'circle-diameter' => '9', 'circle-condition' => '100', 'coordinate-geometry' => '10',
            'statistical-report' => '40', 'sampling' => 'Selection bias: one club may not represent the school',
            'exclusive' => '0.63', 'union' => '0.6', 'complement' => '0.91', 'independent' => '0.04',
            'dependent' => '0.0476', 'conditional' => '0.5', 'simple-compound' => '5', 'repeated-interest' => '242',
            'compound-formula' => '2163.2', 'frequency' => '2240', 'depreciation' => '3240', 'finance-context' => '2382.03',
            'central-inscribed' => '44', 'chord-angle' => '43', 'external-angle' => '60', 'tangent-length' => '8',
            'chord-secant' => '8', 'sector-segment' => '3.14',
        ];

        foreach ($expected as $key => $answer) {
            $this->assertSame($answer, GradeTenMathematicsContent::exercise($key, 0)['answer'], $key);
        }
        $this->assertSame('1 triangle', GradeTenMathematicsContent::exercise('sine-ambiguous', 1)['answer']);
        $this->assertSame('2 triangles', GradeTenMathematicsContent::exercise('sine-ambiguous', 2)['answer']);
        $this->assertSame('9', GradeTenMathematicsContent::exercise('chord-secant', 1)['answer']);
        $this->assertSame('8', GradeTenMathematicsContent::exercise('chord-secant', 2)['answer']);
        $this->assertSame('0.0156', GradeTenMathematicsContent::exercise('independent', 3)['answer']);
    }
}
