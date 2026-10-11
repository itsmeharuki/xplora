<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Term;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TermAccessController extends Controller
{
    public function update(Request $request, Section $section, Term $term): RedirectResponse
    {
        abort_unless($request->user()?->isTeacher(), 403);
        abort_unless($request->user()->sections()->where('sections.id', $section->id)->exists(), 403);
        abort_unless($term->isPublished(), 404);

        $validated = $request->validate(['unlocked' => ['required', 'boolean']]);

        if ($validated['unlocked']) {
            $section->unlockedTerms()->syncWithoutDetaching([$term->id]);
        } else {
            $section->unlockedTerms()->detach($term->id);
        }

        return back()->with('success', $term->name.($validated['unlocked'] ? ' unlocked' : ' locked').' for '.$section->name.'.');
    }
}
