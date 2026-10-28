<?php

namespace App\Policies;

use App\Models\Section;
use App\Models\Term;
use App\Models\User;

class TermPolicy
{
    public function manageFinalExam(User $user, Term $term, Section $section): bool
    {
        return $user->isTeacher() && $user->isApproved() && $term->isPublished()
            && $user->sections()->whereKey($section->id)->exists();
    }

    public function view(User $user, Term $term): bool
    {
        return $user->isContentAdmin() || ($term->isPublished() && $user->canAccessTerm($term));
    }
}
