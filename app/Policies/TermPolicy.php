<?php

namespace App\Policies;

use App\Models\Term;
use App\Models\User;

class TermPolicy
{
    public function view(User $user, Term $term): bool
    {
        return $user->isContentAdmin() || ($term->isPublished() && $user->canAccessTerm($term));
    }
}
