<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\User;

/**
 * Ownership rules for attempt history. The student who submitted an attempt
 * may always read it; administrators may read any attempt; a teacher may read
 * attempts belonging to students in a section they handle, which is how
 * submissions get checked without exposing other classes.
 */
class AttemptPolicy
{
    public function viewEvaluationAttempt(User $user, EvaluationAttempt $attempt): bool
    {
        return $this->allowed($user, $attempt->user);
    }

    public function viewAssessmentAttempt(User $user, AssessmentAttempt $attempt): bool
    {
        return $this->allowed($user, $attempt->user);
    }

    private function allowed(User $viewer, ?User $owner): bool
    {
        if ($owner === null) {
            return false;
        }

        if ($viewer->id === $owner->id) {
            return true;
        }

        if ($viewer->isContentAdmin()) {
            return true;
        }

        if (! $viewer->isTeacher()) {
            return false;
        }

        if ($owner->role !== Role::Student) {
            return false;
        }

        return in_array($owner->section, $viewer->sectionNames(), true);
    }
}
