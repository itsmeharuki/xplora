<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;

class AssessmentPolicy
{
    public function view(User $user, Assessment $assessment): bool
    {
        return $assessment->isPublished() || $user->isContentAdmin();
    }

    public function attempt(User $user, Assessment $assessment): bool
    {
        // Administrators build assessments; only students take them.
        if (! $user->canTakeQuizzes()) {
            return false;
        }

        if (! $assessment->isPublished()) {
            return false;
        }

        $allowRetries = (bool) config('xplora.assessment.allow_retries');

        if (! $allowRetries) {
            return ! $assessment->attempts()->where('user_id', $user->id)->exists();
        }

        return true;
    }
}
