<?php

namespace App\Http\Controllers;

use App\Actions\GenerateTermAssessment;
use App\Actions\SubmitTermAssessment;
use App\Http\Requests\SubmitAssessmentRequest;
use App\Models\Assessment;
use App\Models\Term;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    public function generate(Request $request, Term $term, GenerateTermAssessment $generate): RedirectResponse
    {
        $this->authorize('view', $term);
        abort_unless($request->user()->canTakeQuizzes() && $term->sectionCompletion($request->user())['ready'], 403);
        $assessment = $generate->handle($term);

        return back()->with($assessment ? 'success' : 'error', $assessment
            ? 'Your section’s final exam is ready.'
            : 'Final exam generation could not finish. Please retry in a moment.');
    }

    /**
     * Show the term assessment. Correct answers stay on the server.
     */
    public function show(Request $request, Assessment $assessment): Response
    {
        $this->authorize('attempt', $assessment);

        $user = $request->user();

        $questions = $assessment->questions()
            ->with(['choices', 'topic:id,title'])
            ->get()
            ->filter(fn ($question) => $question->status->isPublished())
            ->map(fn ($question) => [
                'id' => $question->id,
                'type' => $question->type->value,
                'prompt' => $question->prompt,
                'points' => (int) ($question->pivot->points ?: $question->points),
                'topic' => $question->topic?->title,
                'choices' => $question->type->usesChoices()
                    ? $question->choices->map(fn ($choice) => [
                        'id' => $choice->id,
                        'label' => $choice->label,
                        'value' => $choice->value,
                    ])->values()
                    : [],
            ])->values();

        $attempts = $assessment->attempts()
            ->where('user_id', $user->id)
            ->count();

        return Inertia::render('Assessment/Take', [
            'assessment' => [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'instructions' => $assessment->instructions,
                'passing_score' => $assessment->passing_score,
                'term' => ['name' => $assessment->term->name, 'slug' => $assessment->term->slug],
                'attempts' => $attempts,
            ],
            'questions' => $questions,
        ]);
    }

    /**
     * Grade and persist the assessment atomically.
     */
    public function submit(Request $request, Assessment $assessment, SubmitAssessmentRequest $action): RedirectResponse
    {
        $result = app(SubmitTermAssessment::class)->handle(
            $request->user(),
            $assessment,
            $action->validated('answers'),
            $action->validated('client_token'),
        );

        return redirect()
            ->route('results.assessment', $result['attempt'])
            ->with('success', $result['attempt']->passed
                ? 'Assessment passed. Great job!'
                : 'Assessment saved. Review your results below.');
    }
}
