<?php

namespace App\Support;

use App\Enums\QuestionType;
use App\Models\Question;

/**
 * Server-authoritative answer grading.
 *
 * The browser only ever submits an answer value. Correctness and points
 * are always determined here, on the server.
 */
class AnswerGrader
{
    /**
     * Determine whether a submitted answer is correct for the question.
     */
    public static function isCorrect(Question $question, mixed $submitted): bool
    {
        return match ($question->type) {
            QuestionType::MultipleChoice => self::gradeChoice($question, $submitted),
            QuestionType::TrueFalse => self::gradeTrueFalse($question, $submitted),
            QuestionType::Numeric => self::gradeNumeric($question, $submitted),
            QuestionType::Matching => self::gradeMatching($question, $submitted),
            QuestionType::Ordering => self::gradeOrdering($question, $submitted),
            default => false,
        };
    }

    private static function gradeChoice(Question $question, mixed $submitted): bool
    {
        if ($submitted === null || $submitted === '') {
            return false;
        }

        $choices = $question->choices;
        $correct = $choices->filter(fn ($choice) => $choice->is_correct);

        if ($correct->isEmpty()) {
            return false;
        }

        if (is_numeric($submitted)) {
            return $correct->contains(fn ($choice) => (int) $choice->id === (int) $submitted);
        }

        // Accept a choice value (for example "B") as well as a choice id.
        return $correct->contains(
            fn ($choice) => (string) $choice->value === (string) $submitted,
        );
    }

    private static function gradeTrueFalse(Question $question, mixed $submitted): bool
    {
        $expected = self::normalizeBoolean($question->correct_answer);

        if ($expected === null) {
            return false;
        }

        return self::normalizeBoolean($submitted) === $expected;
    }

    private static function gradeNumeric(Question $question, mixed $submitted): bool
    {
        if (! is_numeric($question->correct_answer) || ! is_numeric((string) $submitted)) {
            return false;
        }

        return abs((float) $submitted - (float) $question->correct_answer) < 0.000001;
    }

    private static function gradeMatching(Question $question, mixed $submitted): bool
    {
        $expected = self::decodeArray($question->correct_answer);

        if (! is_array($expected) || ! is_array($submitted)) {
            return false;
        }

        ksort($expected);
        $submitted = array_map(fn ($value) => (string) $value, $submitted);
        ksort($submitted);

        return $expected === $submitted;
    }

    private static function gradeOrdering(Question $question, mixed $submitted): bool
    {
        $expected = self::decodeArray($question->correct_answer);

        if (! is_array($expected) || ! is_array($submitted)) {
            return false;
        }

        $expected = array_values($expected);
        $submitted = array_values($submitted);

        if (count($expected) !== count($submitted)) {
            return false;
        }

        foreach ($expected as $index => $value) {
            if ((string) $value !== (string) $submitted[$index]) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = strtolower(trim((string) $value));

        if (in_array($value, ['1', 'true', 'yes'], true)) {
            return true;
        }

        if (in_array($value, ['0', 'false', 'no'], true)) {
            return false;
        }

        return null;
    }

    private static function decodeArray(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
