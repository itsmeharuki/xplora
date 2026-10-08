<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Which accounts may read another account's learning record.
 *
 * Administrators can read every student; a teacher is limited to the students
 * registered into a section that an administrator assigned to them.
 */
class UserPolicy
{
    public function viewStudent(User $viewer, User $student): bool
    {
        if ($viewer->isContentAdmin()) {
            return true;
        }

        if (! $viewer->isTeacher()) {
            return false;
        }

        if ($student->role !== Role::Student) {
            return false;
        }

        return in_array($student->section, $viewer->sectionNames(), true);
    }
}
