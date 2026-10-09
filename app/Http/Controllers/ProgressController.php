<?php

namespace App\Http\Controllers;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\TopicProgress;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Inertia\Inertia;
use Inertia\Response;

class ProgressController extends Controller
{
    /**
     * The student's own progress: term bars, topic status, attempt history.
     *
     * Every list on this page is searchable and paginated; the summary cards
     * always cover the full course, never the visible slice.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));

        $terms = Term::query()
            ->published()
            ->with(['topics' => fn ($query) => $query->published()->orderBy('order')])
            ->orderBy('order')
            ->get();

        $progressRows = TopicProgress::where('user_id', $user->id)->get()->keyBy('topic_id');

        $termProgress = $terms->map(function (Term $term) use ($progressRows) {
            $total = $term->topics->count();
            $completed = $term->topics->filter(fn ($topic) => $progressRows->get($topic->id)?->isCompleted())->count();

            return [
                'name' => $term->name,
                'slug' => $term->slug,
                'completed' => $completed,
                'total' => $total,
                'percentage' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
            ];
        })->values();

        $topicRows = $terms->flatMap(function (Term $term) use ($progressRows) {
            return $term->topics->map(function ($topic) use ($term, $progressRows) {
                $row = $progressRows->get($topic->id);

                return [
                    'title' => $topic->title,
                    'slug' => $topic->slug,
                    'term' => $term->name,
                    'term_slug' => $term->slug,
                    'status' => match (true) {
                        $row?->isCompleted() => 'completed',
                        $row?->started_at !== null => 'in_progress',
                        default => 'not_started',
                    },
                    'best_score' => $row?->best_score ?? 0,
                    'attempts' => $row?->attempts_count ?? 0,
                    'last_activity_at' => $row?->last_activity_at?->toISOString(),
                ];
            });
        })->values();

        $evaluationHistory = EvaluationAttempt::with('topic:id,title,slug')
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->get()
            ->map(fn ($attempt) => [
                'id' => $attempt->id,
                'kind' => 'evaluation',
                'title' => $attempt->topic?->title ?: 'Evaluation',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
            ]);

        $assessmentHistory = AssessmentAttempt::with('term:id,name,slug')
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->get()
            ->map(fn ($attempt) => [
                'id' => $attempt->id,
                'kind' => 'assessment',
                'title' => ($attempt->term?->name ?: 'Term').' assessment',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
            ]);

        $history = $evaluationHistory->concat($assessmentHistory)
            ->sortByDesc('submitted_at')
            ->values();

        // Search narrows the three lists below; the summary cards keep the
        // full totals so switching pages or filters never fakes the numbers.
        $matches = fn (string $haystack) => mb_stripos($haystack, $search) !== false;

        $filteredTerms = $search === ''
            ? $termProgress
            : $termProgress->filter(fn (array $row) => $matches($row['name']))->values();

        $filteredTopics = $search === ''
            ? $topicRows
            : $topicRows->filter(fn (array $row) => $matches($row['title']) || $matches($row['term']))->values();

        $filteredHistory = $search === ''
            ? $history
            : $history->filter(fn (array $row) => $matches($row['title']) || $matches($row['kind']))->values();

        $termsPage = $this->page($filteredTerms, 6, (int) $request->query('terms_page', 1));
        $topicsPage = $this->page($filteredTopics, 10, (int) $request->query('page', 1));
        $historyPage = $this->page($filteredHistory, 10, (int) $request->query('history_page', 1));

        $evaluationsTaken = EvaluationAttempt::where('user_id', $user->id)->count();
        $assessmentsTaken = AssessmentAttempt::where('user_id', $user->id)->count();

        return Inertia::render('Student/Progress', [
            'terms' => $termsPage->items(),
            'topics' => $topicsPage->items(),
            'history' => $historyPage->items(),
            'filters' => ['search' => $search],
            'terms_pagination' => $this->pagination($termsPage),
            'topics_pagination' => $this->pagination($topicsPage),
            'history_pagination' => $this->pagination($historyPage),
            'summary' => [
                'topics_completed' => $topicRows->where('status', 'completed')->count(),
                'topics_total' => $topicRows->count(),
                'evaluations_taken' => $evaluationsTaken,
                'assessments_taken' => $assessmentsTaken,
            ],
        ]);
    }

    /**
     * Slice an already-filtered collection like a query paginator would.
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $rows
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, mixed>
     */
    private function page($rows, int $perPage, int $page): LengthAwarePaginator
    {
        $page = max(1, $page);

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    /**
     * @param  \Illuminate\Pagination\LengthAwarePaginator<int, mixed>  $paginator
     * @return array{current_page: int, last_page: int, total: int}
     */
    private function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ];
    }
}
