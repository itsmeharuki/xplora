<?php

namespace Tests\Feature;

use App\Actions\DiscoverLessonVideo;
use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicActivity;
use App\Actions\GenerateTopicEvaluation;
use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Jobs\GenerateLearningContent;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\GradeTenMathematicsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TeacherFinalExamTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_saved_exam_does_not_bypass_empty_or_incomplete_section_and_new_enrollment_relocks_generation(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $exam = $this->makeAssessment($term, [$this->makeNumericQuestion($topic, '3')], ['source_hash' => GenerateTermAssessment::sourceHash($term)]);
        $section = Section::create(['name' => 'Completion gate', 'grade_level' => 'Grade 10']);
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $url = "/teacher/sections/{$section->id}/terms/{$term->id}/final-exam";
        $this->actingAs($teacher)->postJson($url)->assertUnprocessable()
            ->assertJsonPath('message', 'All approved students in this section must complete every topic in this term before generating the final exam.');
        $student = User::factory()->create(['section' => $section->name, 'grade_level' => $section->grade_level]);
        $this->postJson($url)->assertUnprocessable();
        $this->completeTermFor($student, $term);
        $this->postJson($url)->assertAccepted();
        User::factory()->create(['section' => $section->name, 'grade_level' => $section->grade_level]);
        $this->postJson($url)->assertUnprocessable();

        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        $this->assertSame($exam->id, $term->publishedAssessment()->id);
        $this->assertSame(1, $exam->questions()->count());
    }

    public function test_seeded_three_term_exams_generate_from_only_the_selected_term_without_a_provider(): void
    {
        Http::preventStrayRequests();
        Bus::fake([GenerateLearningContent::class]);
        $this->seed(GradeTenMathematicsSeeder::class);
        $section = Section::create(['name' => 'Term isolation', 'grade_level' => 'Grade 10']);
        $student = User::factory()->create(['section' => $section->name, 'grade_level' => $section->grade_level]);
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $this->actingAs($teacher);
        foreach (Term::orderBy('order')->get() as $term) {
            $this->completeTermFor($student, $term);
            $response = $this->postJson("/teacher/sections/{$section->id}/terms/{$term->id}/final-exam")->assertAccepted();
            $job = Bus::dispatched(GenerateLearningContent::class)->first(fn ($job): bool => $job->generationId === $response->json('id'));
            $job->handle(app(GenerateTopicActivity::class), app(GenerateTopicEvaluation::class), app(DiscoverLessonVideo::class), app(GenerateTermAssessment::class));
            $this->assertSame('completed', Cache::get('generation:'.$job->generationId)['status']);
            $exam = $term->assessments()->sole();
            $this->assertSame('verified_curriculum', $exam->generator);
            $this->assertSame(800, $exam->questions()->count());
            $this->assertSame(0, $exam->questions()->whereHas('topic', fn ($query) => $query->where('term_id', '!=', $term->id))->count());
            $this->assertCount(20, $exam->questions()->pluck('questions.topic_id')->unique());
            $this->assertSame(800, $exam->questions()->pluck('prompt')->unique()->count());
            foreach ($exam->questions()->with('choices')->get() as $question) {
                $this->assertCount(4, $question->choices->pluck('label')->unique());
                $this->assertCount(1, $question->choices->where('is_correct', true));
            }
            $this->assertSame($exam->id, app(GenerateTermAssessment::class)->handle($term)->id);
        }
        $this->assertDatabaseCount('assessments', 3);
        Http::assertNothingSent();
    }

    public function test_an_exam_from_a_different_term_cannot_be_overwritten(): void
    {
        Http::preventStrayRequests();
        $term = $this->makeTerm();
        $other = $this->makeTerm();
        $topic = $this->makeTopic($other);
        $exam = $this->makeAssessment($other, [$this->makeNumericQuestion($topic, '3')]);
        $ids = $exam->questions()->pluck('questions.id')->all();

        $this->assertNull(app(GenerateTermAssessment::class)->handle($term, $exam, force: true));
        $this->assertSame($other->id, $exam->fresh()->term_id);
        $this->assertSame($ids, $exam->questions()->pluck('questions.id')->all());
        Http::assertNothingSent();
    }

    public function test_teacher_dashboard_shows_assigned_sections_even_before_terms_are_unlocked(): void
    {
        $term = $this->makeTerm();
        $first = $this->makeTopic($term);
        $second = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create(['section' => 'Orchid', 'grade_level' => 'Grade 10']));
        $section = Section::where('name', $student->section)->sole();
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $other = Section::create(['name' => 'Rose', 'grade_level' => 'Grade 10']);
        $other->unlockedTerms()->attach($term);
        $locked = $this->makeTerm();
        User::factory()->pending()->create(['section' => $section->name, 'grade_level' => $section->grade_level]);
        $student->topicProgress()->create(['topic_id' => $first->id, 'completed_at' => now()]);

        $this->actingAs($teacher)->get('/teacher')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('final_exams', 2)->where('final_exams.0.section_id', $section->id)
            ->where('final_exams.0.term_id', $term->id)->where('final_exams.0.topics_count', 2)
            ->where('final_exams.0.completion', ['completed' => 0, 'total' => 1, 'ready' => false]));
        $student->topicProgress()->create(['topic_id' => $second->id, 'completed_at' => now()]);
        $this->get('/teacher')->assertInertia(fn (Assert $page) => $page
            ->where('final_exams.0.completion', ['completed' => 1, 'total' => 1, 'ready' => true]));
    }

    public function test_assigned_teachers_can_queue_only_when_every_student_completes_the_selected_term(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $this->makeTopic($term);
        $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create(['section' => 'Orchid', 'grade_level' => 'Grade 10']));
        $waiting = User::factory()->create(['section' => $student->section, 'grade_level' => $student->grade_level]);
        $section = Section::where('name', $student->section)->sole();
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $url = "/teacher/sections/{$section->id}/terms/{$term->id}/final-exam";
        $this->postJson($url)->assertUnauthorized();
        foreach ([User::factory()->systemAdmin()->create(), User::factory()->contentAdmin()->create(), $student, User::factory()->create(['role' => Role::Teacher])] as $denied) {
            $this->actingAs($denied)->postJson($url)->assertForbidden();
        }
        $this->actingAs($teacher);
        $section->unlockedTerms()->detach($term);
        $this->postJson($url)->assertUnprocessable();
        $this->completeTermFor($student, $term);
        $this->postJson($url)->assertUnprocessable();
        Bus::assertNotDispatched(GenerateLearningContent::class);
        $this->completeTermFor($waiting, $term);
        $otherTerm = $this->makeTerm();
        $this->makeTopic($otherTerm);
        User::factory()->create(['section' => 'Another section', 'grade_level' => $section->grade_level]);
        User::factory()->pending()->create(['section' => $section->name, 'grade_level' => $section->grade_level]);
        $response = $this->postJson($url)->assertAccepted()->assertJsonStructure(['id']);
        $this->postJson($url)->assertAccepted()->assertJsonPath('id', $response->json('id'));
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
        Bus::assertDispatched(GenerateLearningContent::class, fn ($job): bool => $job->kind === 'exam'
            && $job->resourceId === $term->id && $job->userId === $teacher->id && $job->context['teacher_section_id'] === $section->id);
        $this->getJson('/generation/'.$response->json('id'))->assertOk()->assertJsonPath('status', 'queued');
        $this->postJson($url)->assertAccepted();
    }

    public function test_exam_generation_requires_published_topics_completed_students_and_no_pending_modules(): void
    {
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $student = $this->unlockTermsFor(User::factory()->create(['grade_level' => 'Grade 10']));
        $section = Section::where('name', $student->section)->sole();
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $url = "/teacher/sections/{$section->id}/terms/{$term->id}/final-exam";
        $this->actingAs($teacher)->postJson($url)->assertUnprocessable();
        $this->makeTopic($term);
        $this->completeTermFor($student, $term->fresh());
        $draft = $this->makeTopic($term, ['status' => ContentStatus::Draft, 'document' => ['status' => 'processing']]);
        $this->postJson($url)->assertUnprocessable();
        Bus::assertNotDispatched(GenerateLearningContent::class);
        $draft->delete();
        $this->postJson($url)->assertAccepted();
        $term->update(['status' => ContentStatus::Draft]);
        $this->postJson($url)->assertForbidden();
        Bus::assertDispatchedTimes(GenerateLearningContent::class, 1);
    }

    public function test_worker_rechecks_section_completion_and_teacher_assignment_before_generating(): void
    {
        Http::preventStrayRequests();
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $student = $this->unlockTermsFor(User::factory()->create(['grade_level' => 'Grade 10']));
        $this->completeTermFor($student, $term);
        $section = Section::where('name', $student->section)->sole();
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $response = $this->actingAs($teacher)->postJson("/teacher/sections/{$section->id}/terms/{$term->id}/final-exam")->assertAccepted();
        $job = Bus::dispatched(GenerateLearningContent::class)->sole();
        $generator = $this->mock(GenerateTermAssessment::class);
        $exam = $this->makeAssessment($term, [$this->makeNumericQuestion($topic, '3')]);
        $generator->shouldReceive('handle')->once()->andReturn($exam);
        $student->topicProgress()->delete();
        $job->handle(app(GenerateTopicActivity::class), app(GenerateTopicEvaluation::class), app(DiscoverLessonVideo::class), $generator);
        $this->assertSame('failed', Cache::get('generation:'.$response->json('id'))['status']);
        $this->actingAs($student)->get('/assessments/'.$exam->id)->assertForbidden();
        $this->completeTermFor($student, $term->fresh());
        $job->handle(app(GenerateTopicActivity::class), app(GenerateTopicEvaluation::class), app(DiscoverLessonVideo::class), $generator);
        $this->assertSame('completed', Cache::get('generation:'.$response->json('id'))['status']);
        $teacher->sections()->detach($section);
        try {
            $job->handle(app(GenerateTopicActivity::class), app(GenerateTopicEvaluation::class), app(DiscoverLessonVideo::class), $generator);
            $this->fail('A removed teacher assignment must deny generation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('assessments', 1);
        }
        Http::assertNothingSent();
    }

    public function test_retired_admin_exam_page_redirects_and_write_routes_are_removed(): void
    {
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->systemAdmin()->create());
        $this->get('/admin/assessments')->assertRedirect('/admin');
        $this->post('/admin/terms/'.$term->id.'/assessments')->assertNotFound();
        $this->put('/admin/assessments/1')->assertNotFound();
    }

    public function test_teacher_generation_prepares_one_exam_covering_every_published_topic(): void
    {
        config()->set(['xplora.ai.enabled' => true, 'xplora.ai.api_key' => 'test',
            'xplora.ai.base_url' => 'https://ai.example.test/v1', 'xplora.evaluation.questions_per_topic' => 2]);
        Http::preventStrayRequests();
        Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'questions' => array_map(fn (int $n): array => [
                'type' => 'numeric', 'prompt' => 'Solve 2x + '.$n.' = '.(10 + $n),
                'answer' => '5', 'explanation' => 'Subtract '.$n.' from both sides, then divide by 2. x = 5.',
            ], range(1, 4)),
        ])]]]])]);
        Bus::fake([GenerateLearningContent::class]);
        $term = $this->makeTerm();
        $topics = collect([$this->makeTopic($term), $this->makeTopic($term)]);
        $this->makeTopic($term, ['status' => ContentStatus::Draft]);
        $student = $this->unlockTermsFor(User::factory()->create(['grade_level' => 'Grade 10']));
        $this->completeTermFor($student, $term);
        $section = Section::where('name', $student->section)->sole();
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $this->actingAs($teacher)->postJson("/teacher/sections/{$section->id}/terms/{$term->id}/final-exam")->assertAccepted();
        $job = Bus::dispatched(GenerateLearningContent::class)->sole();
        $job->handle(app(GenerateTopicActivity::class), app(GenerateTopicEvaluation::class), app(DiscoverLessonVideo::class), app(GenerateTermAssessment::class));
        $exam = $term->assessments()->sole();
        $this->assertSame('completed', Cache::get('generation:'.$job->generationId)['status']);
        $this->assertSame(8, $exam->questions()->count());
        $this->assertEqualsCanonicalizing($topics->pluck('id')->all(), $exam->questions()->pluck('questions.topic_id')->unique()->values()->all());
        $this->actingAs($student)->get('/assessments/'.$exam->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('questions', 8)->missing('questions.0.correct_answer')->missing('questions.0.explanation'));
        Http::assertSentCount(2);
    }
}
