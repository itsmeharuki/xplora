<?php

namespace App\Policies;

use App\Actions\GenerateTopicEvaluation;
use App\Models\Evaluation;
use App\Models\User;

class EvaluationPolicy
{
    public function view(User $user, Evaluation $evaluation): bool
    {
        return $evaluation->isPublished() || $user->isContentAdmin();
    }

    public function attempt(User $user, Evaluation $evaluation): bool
    {
        // Administrators write and review evaluations; only students take them.
        if (! $user->canTakeQuizzes()) {
            return false;
        }

        return $evaluation->isPublished()
            && $evaluation->topic !== null
            && $evaluation->topic->isPublished()
            && $evaluation->topic->quizLockReason($user) === null
            && ($evaluation->source_hash === null || $evaluation->source_hash === GenerateTopicEvaluation::sourceHash($evaluation->topic))
            && $user->can('view', $evaluation->topic);
    }
}
