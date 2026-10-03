<?php

namespace App\Actions;

use App\Models\Topic;
use App\Models\TopicProgress;
use Illuminate\Support\Carbon;

/**
 * Applies the configurable topic completion rule to a progress record.
 *
 * Facts (lesson viewed, evaluation done, activity done) are stored first;
 * this action only derives whether the topic is now complete.
 */
class CompleteTopicProgress
{
    public function handle(TopicProgress $progress, Topic $topic): TopicProgress
    {
        if ($progress->completed_at !== null) {
            return $progress;
        }

        $rules = config('xplora.completion');

        $lessonOk = ! $rules['require_lesson'] || $progress->lesson_viewed_at !== null;

        $evaluationOk = ! $rules['require_evaluation']
            || $progress->evaluation_completed_at !== null;

        if ($evaluationOk && $rules['evaluation_must_pass']) {
            $evaluationOk = $topic->evaluations()
                ->whereHas('attempts', function ($query) use ($progress) {
                    $query->where('user_id', $progress->user_id)->where('passed', true);
                })
                ->exists();
        }

        $hasActivity = $topic->publishedActivity() !== null;
        $activityOk = ! $rules['require_activity']
            || ! $hasActivity
            || $progress->activity_completed_at !== null;

        if (! $lessonOk || ! $evaluationOk || ! $activityOk) {
            return $progress;
        }

        $progress->completed_at = Carbon::now();
        $progress->last_activity_at = Carbon::now();
        $progress->save();

        return $progress;
    }
}
