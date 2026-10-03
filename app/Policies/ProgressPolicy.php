<?php

namespace App\Policies;

use App\Models\TopicProgress;
use App\Models\User;

class ProgressPolicy
{
    public function view(User $user, TopicProgress $progress): bool
    {
        return $progress->user_id === $user->id;
    }
}
