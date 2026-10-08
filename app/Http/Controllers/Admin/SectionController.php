<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Models\Section;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Class sections are the unit that students register into and that teachers
 * are assigned, so an administrator has to exist before either can happen.
 */
class SectionController extends Controller
{
    public function store(Request $request, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-system');

        $validated = $request->validate([
            'grade_level' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:30', 'unique:sections,name'],
        ], [
            'name.unique' => 'That section name is already in use — section names must be unique.',
        ]);

        $section = Section::create($validated);

        $audit->handle($request->user(), 'section.created', 'section', $section->id, [
            'grade_level' => $section->grade_level,
            'name' => $section->name,
        ]);

        return back()->with('success', 'Section created.');
    }
}
