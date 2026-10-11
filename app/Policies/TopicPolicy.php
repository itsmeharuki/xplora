<?php

namespace App\Policies;

use App\Models\Topic;
use App\Models\User;

class TopicPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Topic $topic): bool
    {
        return $user->isContentAdmin() || ($topic->isPublished()
            && $topic->term !== null
            && $topic->term->isPublished()
            && $user->canAccessTerm($topic->term));
    }
}
