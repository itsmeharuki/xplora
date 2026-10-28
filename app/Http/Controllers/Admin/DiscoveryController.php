<?php

namespace App\Http\Controllers\Admin;

use App\Actions\DiscoverLessonVideo;
use App\Actions\GenerateTopicActivity;
use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Teacher-triggered automation: find a YouTube video for a lesson and
 * (re)generate the topic's practice game from its content.
 */
class DiscoveryController extends Controller
{
    /**
     * Search YouTube and attach the best match to the topic's lesson.
     */
    public function video(Request $request, Topic $topic, DiscoverLessonVideo $discover, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        $request->validate(['query' => ['nullable', 'string', 'max:120']]);

        $lesson = $topic->lesson ?? $topic->lesson()->make([
            'title' => $topic->title,
            'status' => $topic->status,
            'order' => 0,
        ]);
        $lesson->setRelation('topic', $topic);

        $video = $discover->handle($lesson, $request->string('query')->toString() ?: null);

        if ($video === null) {
            return back()->with('error', 'No suitable video was found. Try again later or paste a URL manually.');
        }

        $audit->handle($request->user(), 'lesson.video_discovered', 'topic', $topic->id, [
            'title' => $video->title,
        ]);

        return back()->with('success', 'Found a video: '.$video->title);
    }

    /**
     * Generate (or regenerate) the topic's mini-game from its content.
     */
    public function activity(Request $request, Topic $topic, GenerateTopicActivity $generate, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        abort_if($topic->isManuallyAuthored(), 409, 'Use the manual minigame editor for this topic.');
        $context = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'learning_objective' => ['nullable', 'string', 'max:1000'],
            'introduction' => ['nullable', 'string', 'max:1000'],
            'sections' => ['sometimes', 'array', 'max:30'],
            'sections.*' => ['array:title,body'],
            'sections.*.title' => ['nullable', 'string', 'max:120'],
            'sections.*.body' => ['nullable', 'string', 'max:5000'],
        ]);

        $activity = $generate->handle($topic, force: true, context: $context);

        if ($activity === null) {
            return back()->with('error', $generate->failureMessage() ?? 'Game generation could not finish. Try again; AI can generate from the topic title alone. If AI is unavailable, saved lesson content or questions are needed for the fallback.');
        }

        $audit->handle($request->user(), 'topic.activity_generated', 'topic', $topic->id, [
            'rounds' => count($activity->rounds()),
        ]);

        return back()->with('success', 'Generated '.count($activity->rounds()).' game rounds from this topic.');
    }
}
