<?php

namespace App\Policies;

use App\Models\Term;
use App\Models\User;

class TermPolicy
{
    public function view(User $user, Term $term): bool
    {
        return $term->isPublished() || $user->isContentAdmin();
    }
}
