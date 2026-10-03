<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    /**
     * Update the topic's evaluation settings.
     */
    public function update(Request $request, Topic $topic, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'passing_score' => ['required', 'integer', 'min:0', 'max:100'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $evaluation = $topic->evaluations()->first();

        if ($evaluation === null) {
            $evaluation = $topic->evaluations()->create($validated);
        } else {
            $evaluation->update($validated);
        }

        $audit->handle($request->user(), 'evaluation.updated', 'topic', $topic->id, [
            'title' => $evaluation->title,
            'status' => $evaluation->status->value,
        ]);

        return back()->with('success', 'Evaluation updated.');
    }
}
