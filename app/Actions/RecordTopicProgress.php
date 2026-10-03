<?php

namespace App\Actions;

use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Records meaningful learning events for a student's topic progress.
 * Stores underlying facts only; percentages are derived elsewhere.
 */
class RecordTopicProgress
{
    public function __construct(private readonly CompleteTopicProgress $completion) {}

    public function markStarted(User $user, Topic $topic): TopicProgress
    {
        $progress = $this->find($user, $topic);

        if ($progress->started_at === null) {
            $progress->started_at = Carbon::now();
        }

        $progress->last_activity_at = Carbon::now();
        $progress->save();

        return $this->completion->handle($progress, $topic);
    }

    public function markLessonViewed(User $user, Topic $topic): TopicProgress
    {
        $progress = $this->find($user, $topic);

        if ($progress->started_at === null) {
            $progress->started_at = Carbon::now();
        }

        $progress->lesson_viewed_at = $progress->lesson_viewed_at ?: Carbon::now();
        $progress->last_activity_at = Carbon::now();
        $progress->save();

        return $this->completion->handle($progress, $topic);
    }

    public function markEvaluationCompleted(User $user, Topic $topic, int $percentage): TopicProgress
    {
        $progress = $this->find($user, $topic);

        $progress->started_at = $progress->started_at ?: Carbon::now();
        $progress->evaluation_completed_at = Carbon::now();
        $progress->best_score = max((int) $progress->best_score, $percentage);
        $progress->attempts_count = (int) $progress->attempts_count + 1;
        $progress->last_activity_at = Carbon::now();
        $progress->save();

        return $this->completion->handle($progress, $topic);
    }

    public function markActivityCompleted(User $user, Topic $topic, int $percentage, bool $completed): TopicProgress
    {
        $progress = $this->find($user, $topic);

        $progress->started_at = $progress->started_at ?: Carbon::now();
        $progress->activity_best_score = max((int) $progress->activity_best_score, $percentage);

        if ($completed && $progress->activity_completed_at === null) {
            $progress->activity_completed_at = Carbon::now();
        }

        $progress->last_activity_at = Carbon::now();
        $progress->save();

        return $this->completion->handle($progress, $topic);
    }

    private function find(User $user, Topic $topic): TopicProgress
    {
        $progress = TopicProgress::firstOrCreate([
            'user_id' => $user->id,
            'topic_id' => $topic->id,
        ]);

        if ($progress->wasRecentlyCreated) {
            // Load the column defaults so derived values never see nulls.
            $progress->refresh();
        }

        return $progress;
    }
}
