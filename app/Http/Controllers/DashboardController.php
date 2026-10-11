<?php

namespace App\Http\Controllers;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\TopicProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * The dashboard answers: where am I, what did I finish,
     * what should I do next, which topics need review.
     *
     * It is the students' learning dashboard. Teachers and administrators
     * never study here — they are routed to their own area.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user?->isTeacher()) {
            return redirect()->route('teacher.dashboard');
        }

        if ($user?->isContentAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $terms = Term::query()
            ->published()
            ->with('unlockedSections:id,name')
            ->with([
                'topics' => fn ($query) => $query->published()
                    ->orderBy('order')
                    ->with(['evaluations' => fn ($evaluations) => $evaluations->published()]),
            ])
            ->orderBy('order')
            ->get();

        $progress = TopicProgress::where('user_id', $user->id)->get()->keyBy('topic_id');

        $accessibleTerms = $terms->filter(fn (Term $term) => $user->canAccessTerm($term));

        $termProgress = $terms->map(function (Term $term) use ($progress, $accessibleTerms) {
            $total = $term->topics->count();
            $completed = $term->topics->filter(fn ($topic) => $progress->get($topic->id)?->isCompleted())->count();

            return [
                'id' => $term->id,
                'locked' => ! $accessibleTerms->contains('id', $term->id),
                'name' => $term->name,
                'slug' => $term->slug,
                'completed' => $completed,
                'total' => $total,
                'percentage' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
            ];
        })->values();

        $continue = $this->nextTopic($accessibleTerms, $progress);

        $recentEvaluationAttempts = EvaluationAttempt::with('topic:id,title,slug,term_id')
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->limit(4)
            ->get()
            ->map(fn ($attempt) => [
                'type' => 'evaluation',
                'title' => $attempt->topic?->title ?: 'Evaluation',
                'detail' => $attempt->percentage.'% · '.($attempt->passed ? 'Passed' : 'Keep practicing'),
                'at' => $attempt->submitted_at?->toISOString(),
            ]);

        $recentAssessmentAttempts = AssessmentAttempt::with('term:id,name,slug')
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->limit(3)
            ->get()
            ->map(fn ($attempt) => [
                'type' => 'assessment',
                'title' => ($attempt->term?->name ?: 'Term').' assessment',
                'detail' => $attempt->percentage.'% · '.($attempt->passed ? 'Passed' : 'Review recommended'),
                'at' => $attempt->submitted_at?->toISOString(),
            ]);

        $recentCompletions = TopicProgress::with('topic:id,title,slug,term_id')
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->limit(4)
            ->get()
            ->map(fn ($row) => [
                'type' => 'completed',
                'title' => $row->topic?->title ?: 'Topic',
                'detail' => 'Topic completed',
                'at' => $row->completed_at?->toISOString(),
            ]);

        $recentActivity = $recentEvaluationAttempts
            ->concat($recentAssessmentAttempts)
            ->concat($recentCompletions)
            ->sortByDesc('at')
            ->take(6)
            ->values();

        $needsReview = $this->needsReview($accessibleTerms, $progress, $user->id);

        $availableAssessment = $accessibleTerms->map(function (Term $term) use ($user) {
            $assessment = $term->publishedAssessment();

            return $assessment ? [
                'id' => $assessment->id,
                'lock_reason' => $assessment->lockReason($user),
                'title' => $assessment->title,
                'term' => ['name' => $term->name, 'slug' => $term->slug],
                'question_count' => $assessment->questions()->count(),
            ] : null;
        })->filter()->values();

        return Inertia::render('Student/Dashboard', [
            'welcome' => $user->display_name ?: $user->username,
            'terms' => $termProgress,
            'continue' => $continue,
            'recentActivity' => $recentActivity,
            'needsReview' => $needsReview,
            'assessments' => $availableAssessment,
        ]);
    }

    /**
     * First published topic the student has not completed yet.
     */
    private function nextTopic($terms, $progress): ?array
    {
        $first = null;

        foreach ($terms as $term) {
            foreach ($term->topics as $topic) {
                $card = [
                    'term' => ['name' => $term->name, 'slug' => $term->slug],
                    'topic' => ['title' => $topic->title, 'slug' => $topic->slug],
                    'estimated_minutes' => $topic->estimated_minutes,
                ];

                $first ??= $card;

                if (! $progress->get($topic->id)?->isCompleted()) {
                    return $card;
                }
            }
        }

        return $first;
    }

    /**
     * Topics attempted but below the evaluation passing score.
     */
    private function needsReview($terms, $progress, int $userId): array
    {
        $rows = [];

        foreach ($terms as $term) {
            foreach ($term->topics as $topic) {
                $row = $progress->get($topic->id);

                if ($row === null || $row->attempts_count === 0) {
                    continue;
                }

                $passing = $topic->publishedEvaluation()?->passing_score ?? 100;

                if ($row->best_score < $passing) {
                    $rows[] = [
                        'title' => $topic->title,
                        'slug' => $topic->slug,
                        'term' => ['name' => $term->name, 'slug' => $term->slug],
                        'best_score' => $row->best_score,
                        'passing_score' => $passing,
                        'completed' => $row->isCompleted(),
                    ];
                }
            }
        }

        return $rows;
    }
}
