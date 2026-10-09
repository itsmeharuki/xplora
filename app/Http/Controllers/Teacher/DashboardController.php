<?php

namespace App\Http\Controllers\Teacher;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A teacher's home: the students registered into the sections an
 * administrator assigned to them, their progress, and the submissions
 * waiting to be checked. Students outside those sections are never queried.
 */
class DashboardController extends Controller
{
    public function show(Request $request): Response
    {
        $teacher = $request->user();
        abort_unless($teacher?->isTeacher(), 403);

        $sections = $teacher->sections()
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['sections.id', 'sections.grade_level', 'sections.name']);

        $sectionNames = $sections->pluck('name')->all();
        $search = trim((string) $request->query('search', ''));

        // Every student of these sections feeds the summary, section counts
        // and pending checks; only the rows shown on this page are paginated.
        $allStudents = User::query()
            ->where('role', Role::Student->value)
            ->whereIn('section', $sectionNames)
            ->get();

        $allIds = $allStudents->pluck('id');

        $students = User::query()
            ->where('role', Role::Student->value)
            ->whereIn('section', $sectionNames)
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('username', 'like', '%'.$search.'%')
                ->orWhere('display_name', 'like', '%'.$search.'%')
                ->orWhere('section', 'like', '%'.$search.'%')))
            ->orderBy('grade_level')
            ->orderBy('section')
            ->orderBy('username')
            ->paginate(10)
            ->withQueryString();
        $publishedTopics = Topic::published()->count();

        // Aggregates stay global so the summary and class average are not
        // skewed by whichever page (or search) is on screen.
        $progress = $this->byUser(
            TopicProgress::whereIn('user_id', $allIds)
                ->selectRaw('user_id, count(completed_at) as completed, max(last_activity_at) as seen')
                ->groupBy('user_id')
                ->get()
        );

        $evaluations = $this->byUser(
            EvaluationAttempt::whereIn('user_id', $allIds)
                ->selectRaw('user_id, count(*) as total, avg(percentage) as average, max(submitted_at) as last')
                ->groupBy('user_id')
                ->get()
        );

        $assessments = $this->byUser(
            AssessmentAttempt::whereIn('user_id', $allIds)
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
                'id_number' => $student->id_number,
                'grade_level' => $student->grade_level,
                'section' => $student->section,
                'completed_topics' => $completed,
                'topics_total' => $publishedTopics,
                'percentage' => $publishedTopics > 0 ? (int) round(($completed / $publishedTopics) * 100) : 0,
                'evaluations_taken' => (int) ($eval->total ?? 0),
                'evaluations_average' => $eval?->average !== null ? (int) round((float) $eval->average) : null,
                'assessments_taken' => (int) ($assessment->total ?? 0),
                'assessments_average' => $assessment?->average !== null ? (int) round((float) $assessment->average) : null,
                'last_active_at' => $this->latest([
                    $stats->seen ?? null,
                    $eval->last ?? null,
                    $assessment->last ?? null,
                ]),
            ];
        })->values();

        $sectionRows = $sections->map(function ($section) use ($allStudents) {
            $count = $allStudents->filter(fn (User $student) => $student->section === $section->name)->count();

            return [
                'id' => $section->id,
                'grade_level' => $section->grade_level,
                'name' => $section->name,
                'students' => $count,
            ];
        })->values();

        $pendingRows = $this->pendingChecks($allIds);

        // The "To check" queue is searchable and paginated; summary.to_check
        // keeps the full count so filtering never hides how much is waiting.
        $pendingSearch = trim((string) $request->query('pending_search', ''));
        $matches = fn (string $haystack) => mb_stripos($haystack, $pendingSearch) !== false;

        $filteredPending = $pendingSearch === ''
            ? $pendingRows
            : $pendingRows->filter(fn (array $row) => $matches($row['student'])
                || $matches($row['title'])
                || $matches($row['kind']))->values();

        $pendingPage = max(1, (int) $request->query('pending_page', 1));
        $pending = new \Illuminate\Pagination\LengthAwarePaginator(
            $filteredPending->forPage($pendingPage, 8)->values(),
            $filteredPending->count(),
            8,
            $pendingPage,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()],
        );

        $averages = $evaluations->pluck('average')
            ->concat($assessments->pluck('average'))
            ->filter(fn ($value) => $value !== null);

        return Inertia::render('Teacher/Dashboard', [
            'sections' => $sectionRows,
            'students' => $rows,
            'pending' => $pending->items(),
            'filters' => ['search' => $search, 'pending_search' => $pendingSearch],
            'pagination' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'total' => $students->total(),
            ],
            'pending_pagination' => [
                'current_page' => $pending->currentPage(),
                'last_page' => $pending->lastPage(),
                'total' => $pending->total(),
            ],
            'summary' => [
                'sections' => $sectionRows->count(),
                'students' => $allStudents->count(),
                'to_check' => $pendingRows->count(),
                'class_average' => $averages->isNotEmpty() ? (int) round((float) $averages->avg()) : null,
            ],
        ]);
    }

    /**
     * Submissions from this teacher's students that can be opened and checked.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $ids
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function pendingChecks($ids)
    {
        $evaluationRows = EvaluationAttempt::with('user:id,display_name,username')
            ->with('topic:id,title')
            ->whereIn('user_id', $ids)
            ->latest('submitted_at')
            ->get()
            ->map(fn (EvaluationAttempt $attempt) => [
                'id' => $attempt->id,
                'kind' => 'evaluation',
                'title' => $attempt->topic?->title ?: 'Evaluation',
                'student' => $attempt->user?->displayName() ?: 'Student',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'url' => "/results/evaluations/{$attempt->id}",
            ]);

        $assessmentRows = AssessmentAttempt::with('user:id,display_name,username')
            ->with('term:id,name')
            ->whereIn('user_id', $ids)
            ->latest('submitted_at')
            ->get()
            ->map(fn (AssessmentAttempt $attempt) => [
                'id' => $attempt->id,
                'kind' => 'assessment',
                'title' => ($attempt->term?->name ?: 'Term').' assessment',
                'student' => $attempt->user?->displayName() ?: 'Student',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'url' => "/results/assessments/{$attempt->id}",
            ]);

        return $evaluationRows
            ->concat($assessmentRows)
            ->sortByDesc('submitted_at')
            ->values();
    }

    /**
     * Index an aggregate query result by user_id.
     */
    private function byUser($rows)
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
