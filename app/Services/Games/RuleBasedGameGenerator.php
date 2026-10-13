<?php

namespace App\Services\Games;

use App\Actions\GenerateTopicEvaluation;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Topic;

/**
 * Deterministic fallback for dynamic mini-games. It mines the topic's own
 * question bank first, then pulls simple arithmetic out of the lesson text.
 *
 * This runs whenever no AI key is configured (or the AI call fails), so a
 * topic always gets a playable game.
 */
class RuleBasedGameGenerator
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function generate(Topic $topic, int $limit = 6): array
    {
        if ($topic->document !== null) {
            $evaluation = $topic->evaluations()->first();
            $questions = $evaluation?->source_hash === GenerateTopicEvaluation::sourceHash($topic)
                ? $evaluation->questions()->with('choices')->get()
                : collect();
        } else {
            $questions = $topic->questions()->with('choices')->where('status', 'published')->get();
        }

        $rounds = array_slice($this->fromLesson($topic), 0, $limit);

        foreach ($questions->sortBy(fn (Question $question): int => $question->type === QuestionType::Numeric ? 1 : 0) as $question) {
            if (count($rounds) >= $limit) {
                break;
            }

            $round = $this->fromQuestion($question);

            if ($round !== null) {
                $rounds[] = $round;
            }
        }

        return $rounds;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromQuestion(Question $question): ?array
    {
        return match ($question->type) {
            QuestionType::Numeric => $this->numericRound($question),
            QuestionType::TrueFalse => $this->trueFalseRound($question),
            QuestionType::MultipleChoice => $this->choiceRound($question),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function numericRound(Question $question): ?array
    {
        if (! is_numeric($question->correct_answer)) {
            return null;
        }

        $answer = $this->tidy((float) $question->correct_answer);

        return [
            'type' => 'arithmetic',
            'prompt' => $question->prompt,
            'answer' => $answer,
            'options' => $this->numericOptions($answer),
            'explanation' => $question->explanation,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function trueFalseRound(Question $question): ?array
    {
        $raw = mb_strtolower(trim((string) $question->correct_answer));

        if ($raw === '') {
            return null;
        }

        $answer = in_array($raw, ['1', 'true', 'yes', 't'], true) ? 'true' : 'false';

        return [
            'type' => 'true_false',
            'prompt' => $question->prompt,
            'answer' => $answer,
            'options' => ['True', 'False'],
            'explanation' => $question->explanation,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function choiceRound(Question $question): ?array
    {
        $choices = $question->choices;
        $correct = $choices->firstWhere('is_correct', true);

        if ($choices->count() < 2 || $correct === null) {
            return null;
        }

        return [
            'type' => 'multiple_choice',
            'prompt' => $question->prompt,
            'answer' => $correct->label,
            'options' => $choices->pluck('label')->values()->all(),
            'explanation' => $question->explanation,
        ];
    }

    /**
     * Pull simple arithmetic ("3 + 4") out of the lesson prose.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fromLesson(Topic $topic): array
    {
        $lesson = $topic->document !== null ? $topic->lesson : $topic->publishedLesson();

        if ($lesson === null) {
            return [];
        }

        $rounds = [];

        foreach ($lesson->sections as $section) {
            if (! preg_match_all('~(?<![\p{L}\d.])(-?\d+(?:\.\d+)?)\s*([+−\-*/×÷])\s*(-?\d+(?:\.\d+)?)(?:\s*=\s*(-?\d+(?:\.\d+)?))?(?![\p{L}\d]|\.\d)~u', $section->body, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $left = (float) $match[1];
                $right = (float) $match[3];
                $operator = $match[2] === '−' ? '-' : $match[2];

                $answer = match ($operator) {
                    '+' => $left + $right,
                    '-' => $left - $right,
                    '*', '×', 'x' => $left * $right,
                    '/', '÷' => $right != 0.0 ? $left / $right : null,
                    default => null,
                };

                if ($answer === null || (isset($match[4]) && abs($answer - (float) $match[4]) > 0.000001)) {
                    continue;
                }

                $symbol = in_array($operator, ['*', '×'], true) ? '×' : (in_array($operator, ['/', '÷'], true) ? '÷' : $operator);
                $results = ['+' => $left + $right, '-' => $left - $right, '×' => $left * $right, '÷' => $right != 0.0 ? $left / $right : null];
                $matching = array_filter($results, fn (?float $value): bool => $value !== null && abs($value - $answer) < 0.000001);
                if (count($matching) !== 1) {
                    continue;
                }
                $result = $match[4] ?? (string) round($answer, 8);

                $rounds[] = [
                    'type' => 'multiple_choice',
                    'prompt' => "Find the missing symbol: {$match[1]} □ {$match[3]} = {$result}",
                    'answer' => $symbol,
                    'options' => ['+', '-', '×', '÷'],
                    'explanation' => 'Reconnect the module example: '.$match[0],
                ];

                if (count($rounds) >= 8) {
                    return $rounds;
                }
            }
        }

        return $rounds;
    }

    /**
     * @return array<int, int|float>
     */
    private function numericOptions(int|float $answer, int $count = 4): array
    {
        $options = [$answer];

        foreach ([1, -1, 2, -2, 3, -3, 5, -5, 10, -10] as $delta) {
            if (count($options) >= $count) {
                break;
            }

            $candidate = $this->tidy($answer + $delta);

            if ($candidate !== $answer && ! in_array($candidate, $options, true)) {
                $options[] = $candidate;
            }
        }

        // Fallback for tiny/zero answers where nearby deltas collide.
        $multiplier = 2;

        while (count($options) < $count && $multiplier < 12) {
            $candidate = $this->tidy($answer * $multiplier + $multiplier);

            if (! in_array($candidate, $options, true)) {
                $options[] = $candidate;
            }

            $multiplier++;
        }

        shuffle($options);

        return $options;
    }

    private function tidy(float $value): int|float
    {
        $rounded = round($value, 2);

        return fmod($rounded, 1.0) === 0.0 ? (int) $rounded : $rounded;
    }
}
