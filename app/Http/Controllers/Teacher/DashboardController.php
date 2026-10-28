<?php

namespace App\Http\Controllers\Teacher;

use App\Actions\CalculateTermGrade;
use App\Actions\GenerateTermAssessment;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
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
        $sectionId = $request->integer('section');
        $selectedSection = $sectionId ? $sections->firstWhere('id', $sectionId) : null;
        abort_if($sectionId && $selectedSection === null, 403);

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
            ->when($selectedSection, fn ($query) => $query->where('section', $selectedSection->name))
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

        $grades = app(CalculateTermGrade::class)->handle($students->getCollection());
        $rows = $students->getCollection()->map(function (User $student) use ($progress, $evaluations, $assessments, $publishedTopics, $grades) {
            $stats = $progress->get($student->id);
            $eval = $evaluations->get($student->id);
            $assessment = $assessments->get($student->id);
            $completed = (int) ($stats->completed ?? 0);

            return [
                'id' => $student->id,
                'term_grades' => $grades->get($student->id, []),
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

        $sectionPage = $teacher->sections()->with('unlockedTerms:id')->orderBy('grade_level')->orderBy('name')
            ->paginate(6, ['sections.*'], 'sections_page');
        $publishedTerms = Term::published()->orderBy('order')->get(['id', 'name']);

        $sectionRows = $sectionPage->getCollection()->map(function ($section) use ($allStudents, $publishedTerms) {
            $count = $allStudents->filter(fn (User $student) => $student->section === $section->name)->count();

            return [
                'id' => $section->id,
                'grade_level' => $section->grade_level,
                'name' => $section->name,
                'students' => $count,
                'terms' => $publishedTerms->map(fn (Term $term) => [
                    'id' => $term->id,
                    'name' => $term->name,
                    'unlocked' => $section->unlockedTerms->contains('id', $term->id),
                ])->values(),
            ];
        })->values();

        $pendingRows = $this->pendingChecks($allIds);
        $examTerms = $publishedTerms->load(['assessments' => fn ($query) => $query->where('status', 'published')->withCount('questions')->orderBy('id')]);
        $examHashes = [];
        $finalExams = $sectionPage->getCollection()->flatMap(function ($section) use ($examTerms, &$examHashes): Collection {
            return $examTerms->map(function (Term $term) use ($section, &$examHashes): array {
                $exam = $term->publishedAssessment();
                $examHashes[$term->id] ??= GenerateTermAssessment::sourceHash($term);

                return [
                    'section_id' => $section->id,
                    'section' => $section->grade_level.' · '.$section->name,
                    'term_id' => $term->id,
                    'term' => $term->name,
                    'topics_count' => $term->publishedTopics()->count(),
                    'completion' => $term->sectionExamCompletion($section),
                    'generate_url' => route('teacher.final-exams.store', [$section, $term], absolute: false),
                    'exam' => $exam === null ? null : [
                        'id' => $exam->id, 'title' => $exam->title,
                        'questions_count' => $exam->questions_count,
                        'passing_score' => $exam->passing_score,
                        'current' => $exam->source_hash === $examHashes[$term->id] && $exam->questions_count > 0,
                    ],
                ];
            });
        })->values();
        $sectionPending = $selectedSection
            ? $pendingRows->where('section', $selectedSection->name)->values()
            : $pendingRows;

        // The "To check" queue is searchable and paginated; summary.to_check
        // keeps the full count so filtering never hides how much is waiting.
        $pendingSearch = trim((string) $request->query('pending_search', ''));
        $matches = fn (string $haystack) => mb_stripos($haystack, $pendingSearch) !== false;

        $filteredPending = $pendingSearch === ''
            ? $sectionPending
            : $sectionPending->filter(fn (array $row) => $matches($row['student'])
                || $matches($row['title'])
                || $matches($row['kind']))->values();

        $pendingPage = max(1, (int) $request->query('pending_page', 1));
        $pending = new LengthAwarePaginator(
            $filteredPending->forPage($pendingPage, 8)->values(),
            $filteredPending->count(),
            8,
            $pendingPage,
            ['path' => Paginator::resolveCurrentPath()],
        );

        $averages = $evaluations->pluck('average')
            ->concat($assessments->pluck('average'))
            ->filter(fn ($value) => $value !== null);

        return Inertia::render('Teacher/Dashboard', [
            'sections' => $sectionRows,
            'final_exams' => $finalExams,
            'students' => $rows,
            'pending' => $pending->items(),
            'filters' => ['search' => $search, 'pending_search' => $pendingSearch, 'section' => $selectedSection?->id],
            'section_options' => $sections,
            'sections_pagination' => [
                'current_page' => $sectionPage->currentPage(),
                'last_page' => $sectionPage->lastPage(),
                'total' => $sectionPage->total(),
            ],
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
                'sections' => $sections->count(),
                'students' => $allStudents->count(),
                'to_check' => $pendingRows->count(),
                'class_average' => $averages->isNotEmpty() ? (int) round((float) $averages->avg()) : null,
            ],
        ]);
    }

    /**
     * Submissions from this teacher's students that can be opened and checked.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function pendingChecks($ids)
    {
        $evaluationRows = EvaluationAttempt::with('user:id,display_name,username,section')
            ->with('topic:id,title')
            ->whereIn('user_id', $ids)
            ->latest('submitted_at')
            ->get()
            ->map(fn (EvaluationAttempt $attempt) => [
                'id' => $attempt->id,
                'kind' => 'evaluation',
                'section' => $attempt->user?->section,
                'title' => $attempt->topic?->title ?: 'Evaluation',
                'student' => $attempt->user?->displayName() ?: 'Student',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'url' => "/results/evaluations/{$attempt->id}",
            ]);

        $assessmentRows = AssessmentAttempt::with('user:id,display_name,username,section')
            ->with('term:id,name')
            ->whereIn('user_id', $ids)
            ->latest('submitted_at')
            ->get()
            ->map(fn (AssessmentAttempt $attempt) => [
                'id' => $attempt->id,
                'kind' => 'assessment',
                'section' => $attempt->user?->section,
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
