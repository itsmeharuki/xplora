<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\User;
use App\Support\AnswerFormatter;
use App\Support\AnswerGrader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grades and persists one term assessment submission atomically:
 * attempt + answers + result are written in a single transaction.
 */
class SubmitTermAssessment
{
    /**
     * @param  array<string, mixed>  $answers  keyed by question id
     * @return array{attempt: AssessmentAttempt, feedback: array<int, array<string, mixed>>}
     */
    public function handle(User $user, Assessment $assessment, array $answers, ?string $clientToken = null): array
    {
        if ($clientToken !== null) {
            $existing = AssessmentAttempt::where('user_id', $user->id)
                ->where('client_token', $clientToken)
                ->first();

            if ($existing !== null) {
                return ['attempt' => $existing, 'feedback' => $this->feedbackFor($existing)];
            }
        }

        return DB::transaction(function () use ($user, $assessment, $answers, $clientToken) {
            $items = $assessment->questions()
                ->with('choices')
                ->get()
                ->filter(fn ($question) => $question->status === ContentStatus::Published)
                ->values();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'answers' => 'This assessment has no published questions yet.',
                ]);
            }

            if (array_diff(array_map('strval', array_keys($answers)), $items->pluck('id')->map(fn ($id) => (string) $id)->all()) !== []) {
                throw ValidationException::withMessages([
                    'answers' => 'The assessment questions have changed. Reload the assessment before submitting.',
                ]);
            }

            $score = 0;
            $maxScore = 0;

            foreach ($items as $question) {
                $maxScore += (int) ($question->pivot->points ?: $question->points);
            }

            foreach ($items as $question) {
                $submitted = $answers[(string) $question->id] ?? null;
                $isCorrect = $submitted !== null && $submitted !== ''
                    && AnswerGrader::isCorrect($question, $submitted);

                if ($isCorrect) {
                    $score += (int) ($question->pivot->points ?: $question->points);
                }
            }

            $percentage = $maxScore > 0 ? (int) round(($score / $maxScore) * 100) : 0;
            $passed = $percentage >= $assessment->passing_score;

            $attempt = AssessmentAttempt::create([
                'user_id' => $user->id,
                'assessment_id' => $assessment->id,
                'term_id' => $assessment->term_id,
                'score' => $score,
                'max_score' => $maxScore,
                'percentage' => $percentage,
                'passed' => $passed,
                'client_token' => $clientToken,
                'started_at' => now(),
                'submitted_at' => now(),
            ]);

            foreach ($items as $question) {
                $submitted = $answers[(string) $question->id] ?? null;
                $isCorrect = $submitted !== null && $submitted !== ''
                    && AnswerGrader::isCorrect($question, $submitted);

                $attempt->answers()->create([
                    'question_id' => $question->id,
                    'topic_id' => $question->topic_id,
                    'question_prompt' => $question->prompt,
                    'answer' => $submitted,
                    'is_correct' => $isCorrect,
                    'points_earned' => $isCorrect ? (int) ($question->pivot->points ?: $question->points) : 0,
                ]);
            }

            return ['attempt' => $attempt, 'feedback' => $this->feedbackFor($attempt)];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function feedbackFor(AssessmentAttempt $attempt): array
    {
        return $attempt->answers()->with('question.choices')->get()->map(fn ($answer) => [
            'question_id' => $answer->question_id,
            'topic_id' => $answer->topic_id,
            'is_correct' => $answer->is_correct,
            'points_earned' => $answer->points_earned,
            'correct_answer' => $answer->question
                ? AnswerFormatter::correctAnswerDisplay($answer->question)
                : '',
            'explanation' => $answer->question?->explanation,
        ])->all();
    }
}
