<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A class section such as "10-A". Sections are created by an administrator,
 * picked by students at registration and assigned to teachers, which is what
 * limits a teacher's view to their own students.
 */
#[Fillable(['grade_level', 'name'])]
class Section extends Model
{
    public function unlockedTerms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class, 'section_term')->withTimestamps();
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_sections', 'section_id', 'teacher_id')
            ->withTimestamps();
    }

    /**
     * Students registered into this section. Matching is on the section name
     * stored on the user, which is unique across all sections.
     *
     * @return HasMany<User>
     */
    public function students(): HasMany
    {
        return $this->hasMany(User::class, 'section', 'name')
            ->where('role', Role::Student->value);
    }
}
