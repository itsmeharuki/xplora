<?php

namespace App\Services\Ai;

class VerifiedMathQuestions
{
    /**
     * @param  list<array<string, mixed>>  $concepts
     * @param  list<array<string, mixed>>  $existing
     * @return list<array<string, mixed>>
     */
    public function generate(array $concepts, array $existing, int $limit): array
    {
        $remaining = $limit - count($existing);
        $names = implode(' ', array_column($concepts[0]['key_concepts'] ?? [], 'concept_name'));
        if ($limit >= 10 && $remaining > 0 && preg_match('/\baddition\b/i', $concepts[0]['main_topic'] ?? '')) {
            return $this->addition($names, $existing, $remaining);
        }
        if ($limit < 10 || count($existing) < (int) ceil($limit * 0.9) || $remaining < 1 || $remaining > 5 || ! preg_match('/\b(?:solving\s+)?linear equations?\b/i', $names)) {
            return [];
        }
        $excluded = array_map(fn (array $question): string => mb_strtolower(trim($question['prompt'])), $existing);
        $questions = [];
        for ($index = count($existing); count($questions) < $remaining && $index < count($existing) + 100; $index++) {
            $coefficient = 2 + $index % 7;
            $constant = 1 + $index % 19;
            $answer = 4 + $index % 17;
            $result = $coefficient * $answer + $constant;
            $prompt = "Solve for x:\n{$coefficient}x + {$constant} = {$result}";
            if (in_array(mb_strtolower($prompt), $excluded, true)) {
                continue;
            }
            $questions[] = ['type' => 'multiple_choice', 'prompt' => $prompt,
                'choices' => ['x = '.($answer - 2), 'x = '.($answer + 1), 'x = '.$answer, 'x = '.($answer + 2)], 'answer' => 2,
                'explanation' => "1. Subtract {$constant} from both sides: {$coefficient}x = ".($result - $constant).".\n2. Divide both sides by {$coefficient}: x = {$answer}.\n3. Check: {$coefficient} × {$answer} + {$constant} = {$result}.\nThe other choices produce ".($result - 2 * $coefficient).', '.($result + $coefficient).', and '.($result + 2 * $coefficient).', so they do not satisfy the equation.'];
        }

        return $questions;
    }

    /** @param list<array<string, mixed>> $existing @return list<array<string, mixed>> */
    private function addition(string $conceptNames, array $existing, int $remaining): array
    {
        $decimal = (bool) preg_match('/\b(?:(?:addition of|adding) decimals|decimal addition)\b/i', $conceptNames);
        $integers = (bool) preg_match('/\b(?:(?:addition of|adding) (?:signed )?integers|integer addition)\b/i', $conceptNames);
        $wholeNumbers = (bool) preg_match('/\b(?:(?:multi[- ]digit|whole[- ]number|basic) addition|addition with regrouping|addition of (?:whole|natural) numbers)\b/i', $conceptNames);
        $skills = array_keys(array_filter(['whole' => $wholeNumbers, 'decimal' => $decimal, 'integer' => $integers]));
        if ($skills === []) {
            return [];
        }
        $excluded = array_map(fn (array $question): string => mb_strtolower(trim($question['prompt'])), $existing);
        $questions = [];
        for ($index = count($existing); count($questions) < $remaining && $index < count($existing) + 100; $index++) {
            $skill = $skills[$index % count($skills)];
            $left = 127 + $index * 37;
            $right = 86 + $index * 23;
            if ($skill === 'integer') {
                $left = -$left;
            }
            $sum = $left + $right;
            $format = fn (int $value): string => $skill === 'decimal' ? number_format($value / 100, 2, '.', '') : (string) $value;
            $a = $format($left);
            $b = $format($right);
            $answer = $format($sum);
            $prompt = $index % 2 === 0 ? "Calculate {$a} + {$b}." : ($skill === 'decimal'
                ? "Two ribbons measure {$a} m and {$b} m. What is their total length in meters?"
                : ($skill === 'integer' ? "A score starts at {$a} points and increases by {$b} points. What is the new score?"
                    : "A library has {$a} books and receives {$b} more. How many books does it have now?"));
            if (in_array(mb_strtolower($prompt), $excluded, true)) {
                continue;
            }
            $explanation = match ($skill) {
                'decimal' => 'Align the decimal points and add the hundredths, tenths, and ones, carrying when needed. In hundredths, '.$left.' + '.$right.' = '.$sum.'. Divide by 100 to obtain '.$answer.'.',
                'integer' => 'The signs differ. Subtract '.$right.' from '.abs($left).' to get '.abs($sum).'. The negative addend has the larger magnitude, so the sum is '.$answer.'.',
                default => 'Align place values and add each column from right to left, carrying when a column reaches 10. '.$left.' + '.$right.' = '.$sum.'.',
            };
            $questions[] = ['type' => 'multiple_choice', 'prompt' => $prompt,
                'choices' => [$format($sum - 10), $format($sum + 1), $answer, $format($sum + 10)], 'answer' => 2,
                'explanation' => $explanation.' Check using subtraction: '.$answer.' - ('.$b.') = '.$a.'. The other choices fail this check.'];
        }

        return $questions;
    }
}
