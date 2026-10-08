<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Enums\ContentStatus;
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

        $terms = Term::with(['assessments' => fn ($query) => $query->withCount('questions')])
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
                ])->values(),
            ])->values(),
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Create (or rebuild) the assessment for a term from published questions.
     */
    public function store(Request $request, Term $term, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'passing_score' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        // The question build can throw when a term has no published
        // questions. Creating the assessment first would then leave an
        // orphaned draft behind, so both happen in one transaction.
        $assessment = DB::transaction(function () use ($term, $validated) {
            $assessment = Assessment::create([
                'term_id' => $term->id,
                'title' => $validated['title'],
                'instructions' => 'Answer every question. Your score is calculated automatically.',
                'passing_score' => $validated['passing_score'],
                'status' => ContentStatus::Draft->value,
            ]);

            $this->buildQuestions($term, $assessment);

            return $assessment;
        });

        $audit->handle($request->user(), 'assessment.created', 'assessment', $assessment->id, ['term' => $term->name]);

        return back()->with('success', 'Assessment created with published questions.');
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

        DB::transaction(function () use ($request, $assessment, $validated, $audit) {
            $assessment->fill(collect($validated)->except('rebuild')->all());
            $assessment->save();

            if ($request->boolean('rebuild')) {
                $this->buildQuestions($assessment->term, $assessment);
            }

            $audit->handle($request->user(), 'assessment.updated', 'assessment', $assessment->id, [
                'status' => $assessment->status->value,
                'rebuild' => (bool) $request->boolean('rebuild'),
            ]);
        });

        return back()->with('success', 'Assessment updated.');
    }

    /**
     * Pull published questions from each published topic of the term.
     */
    private function buildQuestions(Term $term, Assessment $assessment): void
    {
        $perTopic = (int) config('xplora.assessment.questions_per_topic');

        $assessment->questions()->detach();

        $order = 0;

        foreach ($term->publishedTopics as $topic) {
            $questions = $topic->questions()
                ->published()
                ->inRandomOrder()
                ->limit($perTopic)
                ->get();

            if ($questions->isEmpty()) {
                continue;
            }

            foreach ($questions as $question) {
                $assessment->questions()->attach($question->id, [
                    'topic_id' => $topic->id,
                    'order' => $order++,
                    'points' => $question->points,
                ]);
            }
        }

        if ($order === 0) {
            throw ValidationException::withMessages([
                'questions' => 'Publish some topic questions first — no published questions were found.',
            ]);
        }
    }
}
