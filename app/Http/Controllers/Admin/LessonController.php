<?php

namespace App\Http\Controllers\Admin;

use App\Actions\DiscoverLessonVideo;
use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicActivity;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\RecordAuditLog;
use App\Actions\StartContentGeneration;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLessonRequest;
use App\Models\Topic;
use App\Models\Video;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonController extends Controller
{
    /**
     * Save the lesson body, sections and (optional) short video for a topic.
     *
     * When no video URL is given, Xplora searches YouTube on the server and
     * attaches a suitable clip automatically. A practice game is also
     * generated from the topic's content the first time.
     */
    public function update(
        SaveLessonRequest $request,
        Topic $topic,
        RecordAuditLog $audit,
        DiscoverLessonVideo $discover,
        GenerateTopicActivity $generate,
        GenerateTermAssessment $generateAssessment,
        GenerateTopicEvaluation $generateEvaluation,
    ): RedirectResponse {
        if ($topic->document !== null) {
            throw ValidationException::withMessages(['title' => 'This lesson comes from an uploaded document. Upload a replacement document to change it.']);
        }
        $validated = $request->validated();
        if ($topic->isManuallyAuthored()) {
            if ($topic->isPublished() && ($validated['sections'] ?? []) === []) {
                throw ValidationException::withMessages(['sections' => 'A published manual topic must keep at least one lesson section.']);
            }
            $validated['status'] = $topic->status->value;
        }

        // No manual URL, and auto-fetch not switched off → search YouTube later.
        $autoVideo = empty($validated['video_url']) && $request->boolean('auto_video', ! $topic->isManuallyAuthored());

        $lesson = DB::transaction(function () use ($topic, $validated, $autoVideo) {
            if ($topic->isManuallyAuthored()) {
                $current = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
                if ($current->isPublished() && ($validated['sections'] ?? []) === []) {
                    throw ValidationException::withMessages(['sections' => 'A published manual topic must keep at least one lesson section.']);
                }
                $validated['status'] = $current->status->value;
            }
            // A topic owns exactly one lesson — never create a second row
            // just because the teacher renamed it.
            $lesson = $topic->lesson()->first() ?? $topic->lesson()->create([
                'title' => $validated['title'],
                'status' => $validated['status'],
                'introduction' => $validated['introduction'] ?? null,
                'order' => 0,
            ]);

            $lesson->update([
                'title' => $validated['title'],
                'introduction' => $validated['introduction'] ?? null,
                'status' => $validated['status'],
            ]);

            $lesson->sections()->delete();

            foreach ($validated['sections'] ?? [] as $index => $section) {
                $lesson->sections()->create([
                    'title' => $section['title'] ?? null,
                    'body' => $section['body'],
                    'order' => $index,
                ]);
            }

            $hasVideo = ! empty($validated['video_url']);

            if ($hasVideo) {
                $duration = (int) ($validated['video_duration_seconds'] ?? 0);
                $maxSeconds = (int) config('xplora.video.max_duration_seconds');
                $existingVideo = $lesson->videos()->first();
                $keepsDiscoveredVideo = $existingVideo?->source === 'auto'
                    && $existingVideo->url === $validated['video_url']
                    && $existingVideo->title === ($validated['video_title'] ?? null)
                    && $existingVideo->duration_seconds === $duration;

                if (! $keepsDiscoveredVideo && $duration > $maxSeconds) {
                    throw ValidationException::withMessages([
                        'video_duration_seconds' => 'Videos must be '.$maxSeconds.' seconds or shorter.',
                    ]);
                }

                if ($keepsDiscoveredVideo) {
                    $existingVideo->update(['status' => $validated['status']]);
                } else {
                    $this->storeManualVideo($lesson, $validated, $duration);
                }
            } elseif (! $autoVideo) {
                // Teacher cleared the video and opted out of auto-discovery.
                $lesson->videos()->delete();
            }

            return $lesson;
        });

        if ($topic->isManuallyAuthored()) {
            $audit->handle($request->user(), 'lesson.updated', 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Manual lesson saved.');
        }
        if ($request->boolean('background')) {
            $id = app(StartContentGeneration::class)->handle($request->user(), 'lesson', $topic->id, ['auto_video' => $autoVideo]);
            $audit->handle($request->user(), 'lesson.updated', 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Lesson saved. Content is being prepared in the background.')->with('generation_id', $id);
        }

        // Outside the transaction: a failed or slow lookup must not undo the
        // teacher's content, and the response still succeeds.
        if ($autoVideo) {
            $discover->handle($lesson);
        }

        $generate->handle($topic);
        $evaluation = $generateEvaluation->handle($topic);
        $assessment = $generateAssessment->handle($topic->term);

        $audit->handle($request->user(), 'lesson.updated', 'topic', $topic->id, ['title' => $topic->title]);

        return back()->with('success', 'Lesson saved. '.($evaluation !== null
            ? 'Topic evaluation is ready with '.$evaluation->questions()->count().' questions. '
            : 'Automatic topic evaluation could not finish; save again to retry. ').($assessment !== null
            ? 'The term assessment is up to date.'
            : 'Term assessment generation could not finish yet.'));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function storeManualVideo($lesson, array $validated, int $duration): void
    {
        $url = (string) $validated['video_url'];
        $externalId = Video::extractYoutubeId($url);
        $isYoutube = $externalId !== null || str_contains($url, 'youtu');

        $video = $lesson->videos()->first();

        $payload = [
            'title' => ($validated['video_title'] ?? null) ?: $lesson->title.' video',
            'provider' => $isYoutube ? 'youtube' : 'external',
            'url' => $url,
            'duration_seconds' => $duration,
            'external_id' => $externalId,
            'thumbnail_url' => $externalId ? "https://i.ytimg.com/vi/{$externalId}/hqdefault.jpg" : null,
            'author' => null,
            'source' => 'manual',
            'fetched_at' => now(),
            'status' => $validated['status'],
        ];

        $video ? $video->update($payload) : $lesson->videos()->create($payload);
    }
}
