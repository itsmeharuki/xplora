<?php

namespace App\Services\Documents;

use App\Models\Topic;
use Generator;

class SourceQuestionGenerator
{
    public const VERSION = 'source-v3-solving';

    public function __construct(private readonly DocumentTextCleaner $cleaner) {}

    /** @return list<array<string, mixed>> */
    public function generate(Topic $topic, int $limit, bool $finalExam = false, bool $completeQuiz = false): array
    {
        $topic->loadMissing('lesson');
        if ($topic->lesson === null || $limit < 1) {
            return [];
        }
        $numeric = [...$this->arithmetic($topic, $limit, $finalExam), ...$this->linearEquations($topic, $limit, $finalExam)];
        $questions = array_slice($numeric, 0, $limit);
        $definitions = $this->definitions($topic);
        $terms = array_column($definitions, 'term');
        foreach ($definitions as $definition) {
            if (count($questions) >= $limit) {
                break;
            }
            $others = array_values(array_filter($terms, fn (string $term): bool => mb_strtolower($term) !== mb_strtolower($definition['term'])));
            $choices = [$definition['term'], ...array_slice($others, 0, 3)];
            $explanation = 'The module states: '.$definition['sentence'];
            if ($others === []) {
                $questions[] = ['type' => 'true_false', 'prompt' => 'Evaluate this statement using the module: '.$definition['sentence'], 'answer' => 'true', 'explanation' => $explanation];
                if ($finalExam && count($questions) < $limit) {
                    $questions[] = ['type' => 'true_false', 'prompt' => 'A student claims this description is NOT about '.$definition['term'].': '.$definition['description'].' Is the claim supported by the module?', 'answer' => 'false', 'explanation' => $explanation];
                }

                continue;
            }
            $questions[] = ['type' => 'multiple_choice', 'prompt' => $finalExam
                ? 'A student labels this description as "'.$others[0].'": '.$definition['description'].' Which concept should replace that label to match the module?'
                : 'Which concept matches this description from the module? '.$definition['description'],
                'choices' => $choices, 'answer' => 0, 'explanation' => $explanation];
            if ($finalExam && count($questions) < $limit) {
                $other = $definitions[array_search($others[0], $terms, true)];
                $questions[] = ['type' => 'multiple_choice', 'prompt' => 'Compare the two descriptions from the module: (1) '.$definition['description'].' (2) '.$other['description'].' Which pair correctly identifies them in order?',
                    'choices' => [$definition['term'].'; '.$other['term'], $other['term'].'; '.$definition['term']], 'answer' => 0,
                    'explanation' => $explanation.' The module also states: '.$other['sentence']];
            }
        }
        $seen = array_fill_keys(array_column($questions, 'prompt'), true);
        foreach ($numeric as $question) {
            if (count($questions) >= $limit) {
                break;
            }
            if (! isset($seen[$question['prompt']])) {
                $questions[] = $question;
                $seen[$question['prompt']] = true;
            }
        }
        $fallbackTarget = min($limit, max(count($questions), 5));
        if ($completeQuiz && count($questions) < $fallbackTarget) {
            foreach ($this->sourceChecks($topic, $fallbackTarget - count($questions)) as $question) {
                $questions[] = $question;
            }
        }
        $unique = [];
        foreach ($questions as $question) {
            $unique[$question['prompt']] = $question;
        }

        return array_slice(array_values($unique), 0, $limit);
    }

    /** @return list<array<string, mixed>> */
    private function sourceChecks(Topic $topic, int $limit): array
    {
        $questions = [];
        foreach ($this->sentences($topic) as $rawSentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $this->cleaner->clean($rawSentence)) ?? $rawSentence);
            if (mb_strlen($sentence) < 25 || mb_strlen($sentence) > 400 || ! $this->cleaner->readable($sentence)
                || preg_match('/\b(?:not|no|never|without)\b/iu', $sentence) === 1) {
                continue;
            }
            if (preg_match('/\b(is|are|has|have)\b/iu', $sentence, $match, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $verb = $match[1][0];
            $offset = $match[1][1] + strlen($verb);
            $negated = substr($sentence, 0, $offset).' not'.substr($sentence, $offset);
            foreach ([[$sentence, 'true'], [$negated, 'false']] as [$statement, $answer]) {
                $questions[] = [
                    'type' => 'true_false',
                    'prompt' => 'According to the uploaded module, is this statement accurate? '.$statement,
                    'answer' => $answer,
                    'explanation' => 'Check the claim against the uploaded module: '.$sentence,
                ];
                if (count($questions) >= $limit) {
                    return $questions;
                }
            }
        }

        return $questions;
    }

    /** @return list<array{term: string, description: string, sentence: string}> */
    private function definitions(Topic $topic): array
    {
        $definitions = [];
        foreach ($this->sentences($topic) as $sentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $sentence) ?? $sentence);
            if (mb_strlen($sentence) < 25 || mb_strlen($sentence) > 600 || ! $this->cleaner->readable($sentence)) {
                continue;
            }
            if (preg_match('/^(?:An?\s+|The\s+)?([\p{L}][\p{L}\p{M} -]{1,60}?)\s+(is|are|has|have|means|refers to|describes|relates|combines|represents|measures|contains|consists of|equals)\s+(.+?)\s*[.!?]?$/iu', $sentence, $match) !== 1) {
                continue;
            }
            $term = trim($match[1]);
            if (preg_match('/\b(?:module|lesson|page|example|student|teacher|we|you|they|this|it)\b/iu', $term) === 1) {
                continue;
            }
            $description = ucfirst($match[2]).' '.rtrim($match[3], '.!?');
            $definitions[mb_strtolower($term)] ??= ['term' => $term, 'description' => $description, 'sentence' => $sentence];
            if (count($definitions) >= 5000) {
                break;
            }
        }

        return array_values($definitions);
    }

    /** @return Generator<int, string> */
    private function sentences(Topic $topic): Generator
    {
        $buffer = '';
        foreach ($topic->lesson->sections()->orderBy('order')->orderBy('id')->cursor() as $section) {
            if (preg_match('/[.!?]$/u', $buffer) === 1) {
                $buffer .= "\n\n";
            }
            $buffer .= $this->cleaner->clean($section->body);
            $parts = preg_split('/(?<=[.!?])\s+|\n{2,}|\n(?=(?:A|An|The)\s)/u', $buffer) ?: [$buffer];
            $buffer = array_pop($parts);
            foreach ($parts as $sentence) {
                yield $sentence;
            }
            if (mb_strlen($buffer) > 10000) {
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            yield $buffer;
        }
    }

    /** @return list<array<string, mixed>> */
    private function arithmetic(Topic $topic, int $limit, bool $finalExam): array
    {
        $questions = [];
        $seen = [];
        $tail = '';
        foreach ($topic->lesson->sections()->orderBy('order')->orderBy('id')->cursor() as $section) {
            $text = $tail.$this->cleaner->clean($section->body);
            $tail = mb_substr($text, -200);
            if ($this->cleaner->hasEncodingArtifacts($text)) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\d.])(-?\d+(?:\.\d+)?)\s*([+*×÷\/−-])\s*(-?\d+(?:\.\d+)?)\s*=\s*(-?\d+(?:\.\d+)?)(?![\p{L}\d]|\.\d)/u', $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $operator = $match[2] === '−' ? '-' : $match[2];
                $left = (float) $match[1];
                $right = (float) $match[3];
                $result = $this->calculate($left, $operator, $right);
                if ($result === null || abs($result - (float) $match[4]) > 0.000001) {
                    continue;
                }
                $example = $match[1].' '.$operator.' '.$match[3];
                $items = $finalExam ? [
                    ['expression' => '('.$example.') '.$operator.' '.$match[3], 'result' => $this->calculate($result, $operator, $right)],
                    ['expression' => $match[1].' '.$operator.' ('.$example.')', 'result' => $this->calculate($left, $operator, $result)],
                ] : [['expression' => $example, 'result' => $result]];
                foreach ($items as $item) {
                    if ($item['result'] === null) {
                        continue;
                    }
                    $prompt = ($finalExam ? 'Apply the operation from the module in two steps: ' : 'Calculate the module example: ').$item['expression'].' = ?';
                    if (isset($seen[$prompt])) {
                        continue;
                    }
                    $answer = $finalExam ? (string) round($item['result'], 8) : $match[4];
                    $questions[] = ['type' => 'numeric', 'prompt' => $prompt, 'answer' => $answer,
                        'explanation' => 'Module example: '.$match[0].($finalExam ? ' First solve '.$example.' = '.$match[4].', then apply '.$operator.' again as shown by the parentheses. The result is '.$answer.'.' : '')];
                    $seen[$prompt] = true;
                    if (count($questions) >= $limit) {
                        return $questions;
                    }
                }
            }
        }

        return $questions;
    }

    private function calculate(float $left, string $operator, float $right): ?float
    {
        $result = match ($operator) {
            '+' => $left + $right, '-' => $left - $right, '*', '×' => $left * $right,
            '/', '÷' => $right !== 0.0 ? $left / $right : null,
        };

        return $result !== null && is_finite($result) ? $result : null;
    }

    /** @return list<array<string, mixed>> */
    private function linearEquations(Topic $topic, int $limit, bool $finalExam): array
    {
        $questions = [];
        $seen = [];
        $tail = '';
        foreach ($topic->lesson->sections()->orderBy('order')->orderBy('id')->cursor() as $section) {
            $text = str_replace('−', '-', $tail.$this->cleaner->clean($section->body));
            $tail = mb_substr($text, -200);
            if ($this->cleaner->hasEncodingArtifacts($text)) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\d.])(-?(?:\d+(?:\.\d+)?)?)\s*([a-z])(?:\s*([+-])\s*(\d+(?:\.\d+)?))?\s*=\s*(-?\d+(?:\.\d+)?)(?![\p{L}\d]|\.\d)/u', $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $coefficient = match ($match[1]) {
                    '' => 1.0, '-' => -1.0, default => (float) $match[1]
                };
                $constant = (float) ($match[4] ?: 0) * ($match[3] === '-' ? -1 : 1);
                if ($coefficient === 0.0 || ($coefficient === 1.0 && $constant === 0.0)) {
                    continue;
                }
                $value = ((float) $match[5] - $constant) / $coefficient;
                if (! is_finite($value)) {
                    continue;
                }
                $variable = $match[2];
                $equation = trim(preg_replace('/\s+/u', ' ', $match[0]) ?? $match[0]);
                $items = $finalExam ? [
                    ['target' => $variable.' + '.$variable, 'result' => $value + $value],
                    ['target' => $variable.' + '.$match[5], 'result' => $value + (float) $match[5]],
                ] : [['target' => $variable, 'result' => $value]];
                foreach ($items as $item) {
                    if (! is_finite($item['result'])) {
                        continue;
                    }
                    $prompt = $finalExam
                        ? 'First solve the module equation '.$equation.', then calculate '.$item['target'].'.'
                        : 'Solve the equation from the module: '.$equation.'. Find '.$variable.'.';
                    if (isset($seen[$prompt])) {
                        continue;
                    }
                    $answer = (string) round($item['result'], 8);
                    $questions[] = ['type' => 'numeric', 'prompt' => $prompt, 'answer' => $answer,
                        'explanation' => 'From '.$equation.', subtract '.((string) $constant).' from both sides and divide by '.((string) $coefficient).': '.$variable.' = '.((string) round($value, 8)).'.'.($finalExam ? ' Substitute this value into '.$item['target'].' to get '.$answer.'.' : '')];
                    $seen[$prompt] = true;
                    if (count($questions) >= $limit) {
                        return $questions;
                    }
                }
            }
        }

        return $questions;
    }
}
