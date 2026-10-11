<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;

class AssessmentPolicy
{
    public function view(User $user, Assessment $assessment): bool
    {
        return $user->isContentAdmin() || ($user->canTakeQuizzes() && $assessment->lockReason($user) === null);
    }

    public function attempt(User $user, Assessment $assessment): bool
    {
        // Administrators build assessments; only students take them.
        if (! $user->canTakeQuizzes()) {
            return false;
        }

        return $assessment->lockReason($user) === null;
    }
}
