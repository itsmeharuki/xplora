<?php

namespace App\Policies;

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
        return $evaluation->isPublished()
            && $evaluation->topic !== null
            && $evaluation->topic->isPublished();
    }
}
