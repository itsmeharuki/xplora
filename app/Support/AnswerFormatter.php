<?php

namespace App\Support;

use App\Enums\QuestionType;
use App\Models\Question;

/**
 * Renders the human-readable correct answer for post-submission feedback.
 * Never called before an attempt has been graded.
 */
class AnswerFormatter
{
    public static function correctAnswerDisplay(Question $question): string
    {
        return match ($question->type) {
            QuestionType::MultipleChoice => self::choiceDisplay($question),
            QuestionType::TrueFalse => self::booleanDisplay($question->correct_answer),
            QuestionType::Numeric => (string) $question->correct_answer,
            QuestionType::Matching, QuestionType::Ordering => self::listDisplay($question->correct_answer),
            default => '',
        };
    }

    public static function answerDisplay(Question $question, mixed $answer): string
    {
        if ($answer === null || $answer === '' || $answer === []) {
            return 'No answer';
        }

        if (is_array($answer)) {
            if ($question->type === QuestionType::MultipleChoice) {
                $given = collect($answer);
                $labels = $question->choices
                    ->filter(fn ($choice) => $given->contains(fn ($id) => (string) $id === (string) $choice->id))
                    ->pluck('label')
                    ->all();

                return $labels ? implode(', ', $labels) : 'No answer';
            }

            return implode(', ', array_map('strval', array_values($answer)));
        }

        if ($question->type === QuestionType::MultipleChoice && is_numeric($answer)) {
            return $question->choices->first(fn ($choice) => (string) $choice->id === (string) $answer)?->label
                ?: (string) $answer;
        }

        if ($question->type === QuestionType::TrueFalse) {
            return self::booleanDisplay((string) $answer);
        }

        return (string) $answer;
    }

    private static function choiceDisplay(Question $question): string
    {
        $correct = $question->choices->firstWhere('is_correct', true);

        return (string) ($correct->label ?? '');
    }

    private static function booleanDisplay(mixed $value): string
    {
        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes'], true) ? 'True' : 'False';
    }

    private static function listDisplay(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return (string) $value;
        }

        return implode(' → ', array_map('strval', array_values($value)));
    }
}
