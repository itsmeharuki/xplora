<?php

namespace App\Http\Controllers\Teacher;

use App\Actions\RecordAuditLog;
use App\Actions\StartContentGeneration;
use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Term;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FinalExamController extends Controller
{
    public function store(Request $request, Section $section, Term $term, StartContentGeneration $start): JsonResponse
    {
        $this->authorize('manageFinalExam', [$term, $section]);
        abort_unless($term->publishedTopics()->exists(), 422, 'Publish at least one topic before generating the final exam.');
        abort_unless($term->sectionExamCompletion($section)['ready'], 422, 'All approved students in this section must complete every topic in this term before generating the final exam.');

        return response()->json(['id' => $start->handle($request->user(), 'exam', $term->id, ['teacher_section_id' => $section->id])], 202);
    }

    public function update(Request $request, Section $section, Term $term, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manageFinalExam', [$term, $section]);
        $validated = $request->validate(['passing_score' => ['required', 'integer', 'min:0', 'max:100']]);
        $exam = $term->publishedAssessment();
        abort_if($exam === null, 404);
        $exam->update($validated);
        $audit->handle($request->user(), 'assessment.updated', 'assessment', $exam->id, ['passing_score' => $exam->passing_score]);

        return back()->with('success', 'Final exam passing score saved.');
    }
}
