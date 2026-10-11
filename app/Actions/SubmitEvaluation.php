<?php

namespace App\Actions;

use App\Data\EvaluationResult;
use App\Enums\ContentStatus;
use App\Models\Evaluation;
use App\Models\EvaluationAttempt;
use App\Models\User;
use App\Support\AnswerFormatter;
use App\Support\AnswerGrader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grades and persists one evaluation submission.
 *
 * The browser submits answers only. Correctness, points, score,
 * percentage and pass/fail are always determined here, server-side.
 */
class SubmitEvaluation
{
    public function __construct(private readonly RecordTopicProgress $progress) {}

    /**
     * @param  array<string, mixed>  $answers  keyed by question id
     */
    public function handle(User $user, Evaluation $evaluation, array $answers, ?string $clientToken = null): EvaluationResult
    {
        if ($clientToken !== null) {
            $existing = EvaluationAttempt::where('user_id', $user->id)
                ->where('client_token', $clientToken)
                ->first();

            if ($existing !== null) {
                return $this->resultFromAttempt($existing);
            }
        }

        return DB::transaction(function () use ($user, $evaluation, $answers, $clientToken) {
            $topic = $evaluation->topic;

            $items = $evaluation->evaluationQuestions()
                ->with(['question.choices'])
                ->get()
                ->filter(fn ($item) => $item->question !== null
                    && $item->question->status === ContentStatus::Published)
                ->values();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'answers' => 'This evaluation has no published questions yet.',
                ]);
            }

            if ($evaluation->source_hash !== null && array_diff(
                array_map('strval', array_keys($answers)),
                $items->pluck('question_id')->map(fn ($id) => (string) $id)->all(),
            ) !== []) {
                throw ValidationException::withMessages([
                    'answers' => 'The evaluation questions have changed. Reload the evaluation before submitting.',
                ]);
            }

            $score = 0;
            $maxScore = 0;
            $feedback = [];

            foreach ($items as $item) {
                $question = $item->question;
                $points = (int) ($item->points ?: $question->points);
                $maxScore += $points;

                // Only questions that belong to this evaluation are graded.
                $submitted = $answers[(string) $question->id] ?? null;
                $isCorrect = $submitted !== null && $submitted !== ''
                    && AnswerGrader::isCorrect($question, $submitted);
                $earned = $isCorrect ? $points : 0;
                $score += $earned;

                $feedback[] = [
                    'question_id' => $question->id,
                    'is_correct' => $isCorrect,
                    'points_earned' => $earned,
                    'points_possible' => $points,
                    'correct_answer' => AnswerFormatter::correctAnswerDisplay($question),
                    'explanation' => $question->explanation,
                ];
            }

            $percentage = $maxScore > 0 ? (int) round(($score / $maxScore) * 100) : 0;
            $passed = $percentage >= $evaluation->passing_score;

            $attempt = EvaluationAttempt::create([
                'user_id' => $user->id,
                'evaluation_id' => $evaluation->id,
                'topic_id' => $topic?->id,
                'score' => $score,
                'max_score' => $maxScore,
                'percentage' => $percentage,
                'passed' => $passed,
                'client_token' => $clientToken,
                'started_at' => now(),
                'submitted_at' => now(),
            ]);

            foreach ($items as $item) {
                $question = $item->question;
                $points = (int) ($item->points ?: $question->points);
                $submitted = $answers[(string) $question->id] ?? null;
                $isCorrect = $submitted !== null && $submitted !== ''
                    && AnswerGrader::isCorrect($question, $submitted);

                $attempt->answers()->create([
                    'question_id' => $question->id,
                    'question_prompt' => $question->prompt,
                    'answer' => $submitted,
                    'is_correct' => $isCorrect,
                    'points_earned' => $isCorrect ? $points : 0,
                ]);
            }

            if ($topic !== null) {
                $this->progress->markEvaluationCompleted($user, $topic, $percentage);
            }

            return new EvaluationResult($attempt->setRelation('answers', $attempt->answers()->get()), $feedback);
        });
    }

    private function resultFromAttempt(EvaluationAttempt $attempt): EvaluationResult
    {
        $feedback = $attempt->answers()->with('question')->get()->map(fn ($answer) => [
            'question_id' => $answer->question_id,
            'is_correct' => $answer->is_correct,
            'points_earned' => $answer->points_earned,
            'points_possible' => (int) ($answer->question?->points ?? 0),
            'correct_answer' => $answer->question
                ? AnswerFormatter::correctAnswerDisplay($answer->question)
                : '',
            'explanation' => $answer->question?->explanation,
        ])->all();

        return new EvaluationResult($attempt, $feedback);
    }
}
