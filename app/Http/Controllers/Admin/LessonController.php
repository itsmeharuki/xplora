<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLessonRequest;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonController extends Controller
{
    /**
     * Save the lesson body, sections and (optional) short video for a topic.
     */
    public function update(SaveLessonRequest $request, Topic $topic, RecordAuditLog $audit): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($topic, $validated) {
            $lesson = $topic->lesson()->firstOrCreate(
                ['title' => $validated['title']],
                [
                    'status' => $validated['status'],
                    'introduction' => $validated['introduction'] ?? null,
                ],
            );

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

                if ($duration > $maxSeconds) {
                    throw ValidationException::withMessages([
                        'video_duration_seconds' => 'Videos must be '.$maxSeconds.' seconds or shorter.',
                    ]);
                }

                $video = $lesson->videos()->first();

                $payload = [
                    'title' => ($validated['video_title'] ?? null) ?: $lesson->title.' video',
                    'url' => $validated['video_url'],
                    'duration_seconds' => $duration,
                    'status' => $validated['status'],
                ];

                $video ? $video->update($payload) : $lesson->videos()->create($payload);
            } else {
                $lesson->videos()->delete();
            }
        });

        $audit->handle($request->user(), 'lesson.updated', 'topic', $topic->id, ['title' => $topic->title]);

        return back()->with('success', 'Lesson saved.');
    }
}
