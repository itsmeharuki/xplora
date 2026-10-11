<?php

namespace App\Actions;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Collection;

class CalculateTermGrade
{
    /**
     * @param  Collection<int, User>  $students
     * @return Collection<int, array<int, array<string, mixed>>>
     */
    public function handle(Collection $students): Collection
    {
        $terms = Term::published()->with('publishedTopics:id,term_id')->orderBy('order')->get();
        $quizzes = EvaluationAttempt::whereIn('user_id', $students->pluck('id'))->whereNotNull('submitted_at')
            ->latest('submitted_at')->orderByDesc('id')->get()->groupBy('user_id');
        $exams = AssessmentAttempt::whereIn('user_id', $students->pluck('id'))->whereNotNull('submitted_at')
            ->latest('submitted_at')->orderByDesc('id')->get()->groupBy('user_id');
        $weight = max(0, min(100, (int) config('xplora.grading.quiz_weight', 50)));

        return $students->mapWithKeys(fn (User $student) => [$student->id => $terms->map(function (Term $term) use ($student, $quizzes, $exams, $weight): array {
            $topicIds = $term->publishedTopics->pluck('id');
            $scores = ($quizzes->get($student->id) ?? collect())->whereIn('topic_id', $topicIds)->unique('topic_id');
            $exam = ($exams->get($student->id) ?? collect())->firstWhere('term_id', $term->id);
            $average = $scores->isEmpty() ? null : (float) $scores->avg('percentage');
            $complete = $topicIds->isNotEmpty() && $scores->count() === $topicIds->count() && $exam !== null;

            return [
                'term_id' => $term->id, 'term' => $term->name,
                'quizzes_completed' => $scores->count(), 'quizzes_total' => $topicIds->count(),
                'quiz_average' => $average === null ? null : round($average, 2),
                'exam_score' => $exam?->percentage,
                'grade' => $complete ? round($average * $weight / 100 + $exam->percentage * (100 - $weight) / 100, 2) : null,
                'quiz_weight' => $weight, 'exam_weight' => 100 - $weight,
            ];
        })->all()]);
    }
}
