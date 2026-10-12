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

        $rounds = [];

        foreach ($questions as $question) {
            if (count($rounds) >= $limit) {
                break;
            }

            $round = $this->fromQuestion($question);

            if ($round !== null) {
                $rounds[] = $round;
            }
        }

        foreach ($this->fromLesson($topic) as $round) {
            if (count($rounds) >= $limit) {
                break;
            }

            $rounds[] = $round;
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
            if (! preg_match_all('~(\d+(?:\.\d+)?)\s*([+\-*/×÷x])\s*(\d+(?:\.\d+)?)~u', $section->body, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $left = (float) $match[1];
                $right = (float) $match[3];
                $operator = $match[2];

                $answer = match ($operator) {
                    '+' => $left + $right,
                    '-' => $left - $right,
                    '*', '×', 'x' => $left * $right,
                    '/', '÷' => $right != 0.0 ? $left / $right : null,
                    default => null,
                };

                if ($answer === null) {
                    continue;
                }

                $answer = $this->tidy($answer);
                $symbol = in_array($operator, ['*', 'x'], true) ? '×' : ($operator === '/' ? '÷' : $operator);

                $rounds[] = [
                    'type' => 'arithmetic',
                    'prompt' => "{$this->tidy($left)} {$symbol} {$this->tidy($right)} = ?",
                    'answer' => $answer,
                    'options' => $this->numericOptions($answer),
                    'explanation' => $section->title,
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
