<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The teacher's side of the classroom: an overview of every student and a
 * detail view of their progress and submitted work so it can be checked.
 * Administrators only ever read this data — they never contribute attempts
 * themselves (see User::canTakeQuizzes()).
 */
class StudentProgressController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('manage-content');

        $search = trim((string) $request->query('search', ''));

        $base = User::query()
            ->where('role', Role::Student->value)
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('username', 'like', '%'.$search.'%')
                ->orWhere('display_name', 'like', '%'.$search.'%')
                ->orWhere('section', 'like', '%'.$search.'%')
                ->orWhere('grade_level', 'like', '%'.$search.'%')));

        // The summary covers every student matching the search; only the rows
        // shown on this page are paginated.
        $ids = (clone $base)->pluck('id');

        $students = $base->clone()
            ->orderBy('username')
            ->paginate(10)
            ->withQueryString();
        $publishedTopics = Topic::published()->count();

        $progress = $this->aggregate(
            TopicProgress::whereIn('user_id', $ids)
                // "rows" is a reserved word in MySQL 8, so avoid it as an alias.
                ->selectRaw('user_id, count(completed_at) as completed, max(last_activity_at) as seen')
                ->groupBy('user_id')
                ->get()
        );

        $evaluations = $this->aggregate(
            EvaluationAttempt::whereIn('user_id', $ids)
                ->selectRaw('user_id, count(*) as total, avg(percentage) as average, max(submitted_at) as last')
                ->groupBy('user_id')
                ->get()
        );

        $assessments = $this->aggregate(
            AssessmentAttempt::whereIn('user_id', $ids)
                ->selectRaw('user_id, count(*) as total, avg(percentage) as average, max(submitted_at) as last')
                ->groupBy('user_id')
                ->get()
        );

        $rows = $students->getCollection()->map(function (User $student) use ($progress, $evaluations, $assessments, $publishedTopics) {
            $stats = $progress->get($student->id);
            $eval = $evaluations->get($student->id);
            $assessment = $assessments->get($student->id);

            $completed = (int) ($stats->completed ?? 0);

            return [
                'id' => $student->id,
                'name' => $student->displayName(),
                'username' => $student->username,
                'avatar' => $student->avatar,
                'grade_level' => $student->grade_level,
                'section' => $student->section,
                'completed_topics' => $completed,
                'topics_total' => $publishedTopics,
                'percentage' => $publishedTopics > 0
                    ? (int) round(($completed / $publishedTopics) * 100)
                    : 0,
                'evaluations_taken' => (int) ($eval->total ?? 0),
                'evaluations_average' => $eval?->average !== null ? (int) round((float) $eval->average) : null,
                'assessments_taken' => (int) ($assessment->total ?? 0),
                'assessments_average' => $assessment?->average !== null ? (int) round((float) $assessment->average) : null,
                'last_active_at' => $this->latest(
                    [$stats->seen ?? null, $eval->last ?? null, $assessment->last ?? null]
                ),
            ];
        })->values();

        $withActivity = $ids->filter(function ($id) use ($progress, $evaluations) {
            $stats = $progress->get($id);
            $eval = $evaluations->get($id);

            return (int) ($stats->completed ?? 0) > 0 || (int) ($eval->total ?? 0) > 0;
        })->count();

        $averages = $evaluations->pluck('average')
            ->concat($assessments->pluck('average'))
            ->filter(fn ($value) => $value !== null);

        return Inertia::render('Admin/Students', [
            'students' => $rows,
            'topics_total' => $publishedTopics,
            'summary' => [
                'students' => $ids->count(),
                'with_activity' => $withActivity,
                'attempts' => (int) $evaluations->sum('total') + (int) $assessments->sum('total'),
                'class_average' => $averages->isNotEmpty() ? (int) round((float) $averages->avg()) : null,
            ],
            'filters' => ['search' => $search],
            'pagination' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'total' => $students->total(),
            ],
        ]);
    }

    public function show(Request $request, User $student): Response
    {
        // Administrators see every student; a teacher only the sections
        // an administrator assigned to them (UserPolicy::viewStudent).
        $this->authorize('viewStudent', $student);
        abort_unless($student->role->value === Role::Student->value, 404);

        $search = trim((string) $request->query('search', ''));

        $terms = Term::query()
            ->published()
            ->with([
                'topics' => fn ($query) => $query->published()->orderBy('order'),
            ])
            ->orderBy('order')
            ->get();

        $progress = TopicProgress::with('topic:id,title,order,term_id')
            ->where('user_id', $student->id)
            ->get()
            ->keyBy('topic_id');

        $termRows = $terms->map(function (Term $term) use ($progress) {
            $topics = $term->topics->map(function (Topic $topic) use ($progress) {
                $row = $progress->get($topic->id);

                return [
                    'title' => $topic->title,
                    'started' => $row !== null,
                    'completed' => $row?->isCompleted() ?? false,
                    'attempts' => (int) ($row?->attempts_count ?? 0),
                    'best_score' => (int) ($row?->best_score ?? 0),
                ];
            })->values();

            $completed = $topics->filter(fn ($topic) => $topic['completed'])->count();

            return [
                'name' => $term->name,
                'completed' => $completed,
                'total' => $topics->count(),
                'percentage' => $topics->count() > 0
                    ? (int) round(($completed / $topics->count()) * 100)
                    : 0,
                'topics' => $topics,
            ];
        })->values();

        $evaluationAttempts = EvaluationAttempt::with('topic:id,title,slug,term_id')
            ->where('user_id', $student->id)
            ->latest('submitted_at')
            ->get()
            ->map(fn (EvaluationAttempt $attempt) => [
                'id' => $attempt->id,
                'title' => $attempt->topic?->title ?: 'Evaluation',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'url' => "/results/evaluations/{$attempt->id}",
            ]);

        $assessmentAttempts = AssessmentAttempt::with('term:id,name,slug')
            ->where('user_id', $student->id)
            ->latest('submitted_at')
            ->get()
            ->map(fn (AssessmentAttempt $attempt) => [
                'id' => $attempt->id,
                'title' => ($attempt->term?->name ?: 'Term').' assessment',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'url' => "/results/assessments/{$attempt->id}",
            ]);

        // Search narrows every list below; the summary cards keep full totals
        // so paging or filtering never fakes the numbers.
        $matches = fn (string $haystack) => mb_stripos($haystack, $search) !== false;

        $filteredTerms = $search === ''
            ? $termRows
            : $termRows->filter(fn (array $row) => $matches($row['name']))->values();

        $filteredEvaluations = $search === ''
            ? $evaluationAttempts
            : $evaluationAttempts->filter(fn (array $row) => $matches($row['title']))->values();

        $filteredAssessments = $search === ''
            ? $assessmentAttempts
            : $assessmentAttempts->filter(fn (array $row) => $matches($row['title']))->values();

        $termsPage = $this->page($filteredTerms, 6, (int) $request->query('terms_page', 1));
        $evaluationsPage = $this->page($filteredEvaluations, 10, (int) $request->query('page', 1));
        $assessmentsPage = $this->page($filteredAssessments, 10, (int) $request->query('assessments_page', 1));

        $completed = $termRows->sum('completed');
        $attemptPercentages = $evaluationAttempts->pluck('percentage')
            ->concat($assessmentAttempts->pluck('percentage'));

        return Inertia::render('Admin/StudentProgress', [
            // The teacher build of this page swaps in the teacher shell.
            'viewer' => $request->user()?->isTeacher() ? 'teacher' : 'admin',
            'student' => [
                'id' => $student->id,
                'name' => $student->displayName(),
                'username' => $student->username,
                'avatar' => $student->avatar,
                'grade_level' => $student->grade_level,
                'section' => $student->section,
            ],
            'terms' => $termsPage->items(),
            'evaluationAttempts' => $evaluationsPage->items(),
            'assessmentAttempts' => $assessmentsPage->items(),
            'filters' => ['search' => $search],
            'terms_pagination' => $this->pagination($termsPage),
            'evaluations_pagination' => $this->pagination($evaluationsPage),
            'assessments_pagination' => $this->pagination($assessmentsPage),
            'summary' => [
                'completed_topics' => (int) $completed,
                'topics_total' => $termRows->sum('total'),
                'evaluations_taken' => $evaluationAttempts->count(),
                'assessments_taken' => $assessmentAttempts->count(),
                'average_score' => $attemptPercentages->count() > 0
                    ? (int) round((float) $attemptPercentages->avg())
                    : null,
            ],
        ]);
    }

    /**
     * Slice an already-filtered collection like a query paginator would.
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $rows
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, mixed>
     */
    private function page($rows, int $perPage, int $page): \Illuminate\Pagination\LengthAwarePaginator
    {
        $page = max(1, $page);

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()],
        );
    }

    /**
     * @param  \Illuminate\Pagination\LengthAwarePaginator<int, mixed>  $paginator
     * @return array{current_page: int, last_page: int, total: int}
     */
    private function pagination(\Illuminate\Pagination\LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * Index an aggregate query result by user_id.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function aggregate($rows)
    {
        $keyed = collect();

        foreach ($rows as $row) {
            $keyed->put((int) $row->user_id, $row);
        }

        return $keyed;
    }

    /**
     * @param  array<int, string|null>  $values
     */
    private function latest(array $values): ?string
    {
        $timestamps = array_filter($values, fn ($value) => $value !== null);

        if ($timestamps === []) {
            return null;
        }

        $max = max(array_map(fn ($value) => (string) $value, $timestamps));

        return $max === '' ? null : $max;
    }
}
