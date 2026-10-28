<?php

namespace Tests\Feature;

use App\Actions\GenerateTermAssessment;
use App\Models\Term;
use App\Models\Topic;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\GradeTenLessonVideoSeeder;
use Database\Seeders\GradeTenMathematicsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class GradeTenLessonVideoTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_all_sixty_lessons_expose_their_verified_youtube_video_and_reseeding_preserves_content(): void
    {
        Http::preventStrayRequests();
        $this->seed(GradeTenMathematicsSeeder::class);
        $hashes = Term::orderBy('id')->get()->map(fn (Term $term): string => GenerateTermAssessment::sourceHash($term))->all();
        $this->seed(GradeTenLessonVideoSeeder::class);
        $this->actingAs($this->unlockTermsFor(User::factory()->create()));

        $this->assertDatabaseCount('videos', 60);
        $this->assertSame(60, Video::pluck('external_id')->unique()->count());
        foreach (Topic::with('term')->get() as $topic) {
            $video = $topic->publishedLesson()->videos->sole();
            $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/', $video->embedUrl());
            $this->assertSame($video->external_id, Video::extractYoutubeId($video->watchUrl()));
            $this->assertSame('auto', $video->source);
            $this->get(route('topics.show', [$topic->term, $topic]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('lesson.videos', 1)->where('lesson.videos.0.embed_url', $video->embedUrl())
                ->where('lesson.videos.0.watch_url', $video->watchUrl())->where('lesson.videos.0.title', $video->title));
        }
        $first = Video::first();
        $manual = $first->lesson->videos()->create(['title' => 'Teacher selected clip', 'provider' => 'youtube',
            'url' => 'https://www.youtube.com/watch?v=9fS0uA4iLxI', 'external_id' => '9fS0uA4iLxI', 'source' => 'manual', 'status' => 'published']);
        $manualFields = $manual->refresh()->getRawOriginal();
        $ids = Video::pluck('id')->all();

        $this->seed(GradeTenLessonVideoSeeder::class);

        $this->assertSame($ids, Video::pluck('id')->all());
        $this->assertSame($manualFields, $manual->fresh()->getRawOriginal());
        $this->actingAs(User::factory()->contentAdmin()->create());
        foreach (Topic::all() as $topic) {
            $lesson = $topic->publishedLesson();
            $video = $lesson->videos->first();
            $this->put('/admin/topics/'.$topic->id.'/lesson', [
                'title' => $lesson->title, 'introduction' => $lesson->introduction, 'status' => 'published',
                'sections' => $lesson->sections->map(fn ($section): array => $section->only(['title', 'body']))->all(),
                'video_title' => $video->title, 'video_url' => $video->url,
                'video_duration_seconds' => $video->duration_seconds, 'auto_video' => false,
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame($ids, Video::pluck('id')->all());
        $this->assertSame($hashes, Term::orderBy('id')->get()->map(fn (Term $term): string => GenerateTermAssessment::sourceHash($term))->all());
        $this->assertDatabaseCount('lesson_sections', 360);
        $this->assertDatabaseCount('questions', 1200);
        $this->assertDatabaseCount('activities', 60);
        Http::assertNothingSent();
    }

    public function test_missing_curriculum_topic_rolls_back_the_entire_video_import(): void
    {
        $this->seed(GradeTenMathematicsSeeder::class);
        Topic::orderByDesc('id')->first()->delete();

        try {
            $this->seed(GradeTenLessonVideoSeeder::class);
            $this->fail('An incomplete curriculum must not leave a partial video import.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseCount('videos', 0);
        }
    }

    #[TestWith(['embeddable', false])]
    #[TestWith(['playability_status', 'UNPLAYABLE'])]
    #[TestWith(['duration_seconds', 0])]
    #[TestWith(['external_id', 'not-an-id'])]
    #[TestWith(['title', ''])]
    public function test_unverified_catalog_entries_are_rejected_before_import(string $field, mixed $value): void
    {
        $seeder = new class extends GradeTenLessonVideoSeeder
        {
            public string $field;

            public mixed $value;

            public function catalog(): array
            {
                $catalog = parent::catalog();
                $catalog[59][$this->field] = $this->value;

                return $catalog;
            }
        };
        $seeder->field = $field;
        $seeder->value = $value;
        try {
            $seeder->run();
            $this->fail('Unverified video metadata must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Invalid or unverified curriculum video', $exception->getMessage());
            $this->assertDatabaseCount('videos', 0);
        }
    }
}
