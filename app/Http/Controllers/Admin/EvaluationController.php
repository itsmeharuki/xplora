<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\RecordAuditLog;
use App\Actions\StartContentGeneration;
use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    /**
     * Update the topic's evaluation settings.
     */
    public function update(Request $request, Topic $topic, RecordAuditLog $audit, GenerateTopicEvaluation $generateEvaluation, GenerateTermAssessment $generateAssessment): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'passing_score' => ['required', 'integer', 'min:0', 'max:100'],
            'status' => ['required', 'in:draft,published,archived'],
            'regenerate' => ['sometimes', 'boolean'],
        ]);
        unset($validated['regenerate']);

        $evaluation = $topic->evaluations()->first();

        if ($evaluation === null) {
            $evaluation = $topic->evaluations()->create($validated);
        } else {
            $evaluation->update($validated);
        }

        if ($topic->isManuallyAuthored()) {
            $evaluation->update(['generator' => 'manual', 'status' => $topic->status]);
            $audit->handle($request->user(), 'evaluation.updated', 'topic', $topic->id, $validated);

            return back()->with('success', 'Manual assessment settings saved.');
        }
        if (! $request->boolean('regenerate') && $evaluation->questions()->exists()) {
            $audit->handle($request->user(), 'evaluation.updated', 'topic', $topic->id, $validated);

            return back()->with('success', 'Assessment settings saved.');
        }

        if ($request->boolean('background')) {
            $id = app(StartContentGeneration::class)->handle($request->user(), 'evaluation', $topic->id, ['force' => $request->boolean('regenerate')]);
            $audit->handle($request->user(), 'evaluation.updated', 'topic', $topic->id, ['title' => $evaluation->title]);

            return back()->with('success', 'Quiz settings saved. Questions are being prepared.')->with('generation_id', $id);
        }
        $generated = $generateEvaluation->handle($topic, force: $request->boolean('regenerate'));
        if ($generated !== null) {
            $generateAssessment->handle($topic->term);
        }

        $audit->handle($request->user(), 'evaluation.updated', 'topic', $topic->id, [
            'title' => $evaluation->title,
            'status' => $evaluation->status->value,
        ]);

        if ($request->boolean('regenerate') && $generated === null) {
            return back()->with('error', ($generateEvaluation->failureMessage() ?? 'AI could not generate new questions. Please try again.').' Evaluation settings are saved and any previous questions are preserved.');
        }

        return back()->with('success', $generated !== null
            ? 'Evaluation updated with '.$generated->questions()->count().' questions.'
            : 'Evaluation updated. Automatic question generation will retry when you save the topic or lesson.');
    }
}
