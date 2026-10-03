<?php

namespace App\Http\Controllers;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\TopicProgress;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProgressController extends Controller
{
    /**
     * The student's own progress: term bars, topic status, attempt history.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();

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
            ->limit(10)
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
            ->limit(10)
            ->get()
            ->map(fn ($attempt) => [
                'id' => $attempt->id,
                'kind' => 'assessment',
                'title' => ($attempt->term?->name ?: 'Term').' assessment',
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
            ]);

        return Inertia::render('Student/Progress', [
            'terms' => $termProgress,
            'topics' => $topicRows,
            'history' => $evaluationHistory->concat($assessmentHistory)
                ->sortByDesc('submitted_at')
                ->values(),
            'summary' => [
                'topics_completed' => $topicRows->where('status', 'completed')->count(),
                'topics_total' => $topicRows->count(),
                'evaluations_taken' => $evaluationHistory->count(),
                'assessments_taken' => $assessmentHistory->count(),
            ],
        ]);
    }
}
