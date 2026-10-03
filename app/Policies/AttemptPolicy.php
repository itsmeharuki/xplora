<?php

namespace App\Policies;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\User;

/**
 * Shared ownership rules for attempt history. Only the student who
 * submitted an attempt (or a system administrator) may read it.
 */
class AttemptPolicy
{
    public function viewEvaluationAttempt(User $user, EvaluationAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id || $user->isSystemAdmin();
    }

    public function viewAssessmentAttempt(User $user, AssessmentAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id || $user->isSystemAdmin();
    }
}
