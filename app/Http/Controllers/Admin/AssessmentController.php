<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GenerateTermAssessment;
use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Term;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    /**
     * Assessments grouped by term, searchable by term or assessment title.
     * The list is grouped, so it filters instead of paginating.
     */
    public function index(Request $request): Response
    {
        $this->authorize('manage-content');

        $search = trim((string) $request->query('search', ''));

        $terms = Term::with(['assessments' => fn ($query) => $query->withCount('questions')->with('questions.choices')])
            ->orderBy('order')
            ->get();

        if ($search !== '') {
            $terms = $terms
                ->map(function (Term $term) use ($search) {
                    // A matching term keeps all of its assessments.
                    if (stripos($term->name, $search) !== false) {
                        return $term;
                    }

                    $term->setRelation(
                        'assessments',
                        $term->assessments->filter(
                            fn (Assessment $assessment) => stripos($assessment->title, $search) !== false
                        )->values(),
                    );

                    return $term;
                })
                ->filter(fn (Term $term) => $term->assessments->isNotEmpty())
                ->values();
        }

        return Inertia::render('Admin/Assessments', [
            'terms' => $terms->map(fn (Term $term) => [
                'id' => $term->id,
                'name' => $term->name,
                'assessments' => $term->assessments->map(fn (Assessment $assessment) => [
                    'id' => $assessment->id,
                    'title' => $assessment->title,
                    'status' => $assessment->status->value,
                    'passing_score' => $assessment->passing_score,
                    'questions_count' => $assessment->questions_count,
                    'questions' => $assessment->questions->map(fn ($question) => [
                        'id' => $question->id, 'prompt' => $question->prompt,
                        'answer' => $question->correct_answer ?? $question->choices->firstWhere('is_correct', true)?->label,
                        'explanation' => $question->explanation,
                    ])->values(),
                ])->values(),
            ])->values(),
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Generate a draft assessment from the term's published lesson content.
     */
    public function store(Request $request, Term $term, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        $assessment = app(GenerateTermAssessment::class)->handle($term);

        if ($assessment === null) {
            throw ValidationException::withMessages(['questions' => 'Final exam generation could not finish. Check the AI connection and retry. Every published topic needs a complete set of advanced questions.']);
        }

        $audit->handle($request->user(), 'assessment.created', 'assessment', $assessment->id, ['term' => $term->name]);

        return back()->with('success', 'Assessment generated from the term lessons.');
    }

    /**
     * Update title, passing score, status; optionally rebuild questions.
     */
    public function update(Request $request, Assessment $assessment, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'passing_score' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'status' => ['sometimes', 'required', 'in:draft,published,archived'],
            'rebuild' => ['sometimes', 'boolean'],
        ]);

        if ($request->boolean('rebuild')) {
            $generated = app(GenerateTermAssessment::class)->handle($assessment->term, $assessment, collect($validated)->except('rebuild')->all(), true);
            if ($generated === null) {
                throw ValidationException::withMessages(['questions' => 'Assessment generation failed. Add published lesson content or topic questions for every topic, then try again.']);
            }
        }

        DB::transaction(function () use ($request, $assessment, $validated, $audit) {
            $assessment->fill(collect($validated)->except('rebuild')->all());
            $assessment->save();

            $audit->handle($request->user(), 'assessment.updated', 'assessment', $assessment->id, [
                'status' => $assessment->status->value,
                'rebuild' => (bool) $request->boolean('rebuild'),
            ]);
        });

        return back()->with('success', 'Assessment updated.');
    }
}
