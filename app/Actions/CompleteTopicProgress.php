<?php

namespace App\Actions;

use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        $documentLesson = $topic->document !== null;

        $lessonOk = (! $documentLesson && ! $rules['require_lesson']) || $progress->lesson_viewed_at !== null;

        $evaluationOk = (! $documentLesson && ! $rules['require_evaluation'])
            || $progress->evaluation_completed_at !== null;

        if ($evaluationOk && $rules['evaluation_must_pass']) {
            $evaluationOk = $topic->evaluations()
                ->whereHas('attempts', function ($query) use ($progress) {
                    $query->where('user_id', $progress->user_id)->where('passed', true);
                })
                ->exists();
        }

        $hasActivity = $topic->publishedActivity() !== null;
        $activityOk = (! $documentLesson && (! $rules['require_activity'] || ! $hasActivity))
            || $progress->activity_completed_at !== null;

        if (! $lessonOk || ! $evaluationOk || ! $activityOk) {
            return $progress;
        }

        $progress->completed_at = Carbon::now();
        $progress->last_activity_at = Carbon::now();
        $progress->save();

        DB::afterCommit(function () use ($progress, $topic): void {
            $student = User::find($progress->user_id);
            if ($student !== null && $topic->term->sectionCompletion($student)['ready']) {
                app(StartContentGeneration::class)->handle($student, 'exam', $topic->term_id);
            }
        });

        return $progress;
    }
}
