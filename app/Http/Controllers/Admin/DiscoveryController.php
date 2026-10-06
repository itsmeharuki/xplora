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

        $lesson = $topic->lesson;

        if ($lesson === null) {
            return back()->with('error', 'Save the lesson first so a video can be attached.');
        }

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

        $activity = $generate->handle($topic, force: true);

        if ($activity === null) {
            return back()->with('error', 'Not enough content to build a game yet. Add a lesson or questions first.');
        }

        $audit->handle($request->user(), 'topic.activity_generated', 'topic', $topic->id, [
            'rounds' => count($activity->rounds()),
        ]);

        return back()->with('success', 'Generated '.count($activity->rounds()).' game rounds from this topic.');
    }
}
