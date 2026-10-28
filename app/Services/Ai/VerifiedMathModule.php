<?php

namespace App\Services\Ai;

use App\Models\Topic;

class VerifiedMathModule
{
    /** @return array{concepts: list<array<string, mixed>>, module: array<string, mixed>, questions: list<array<string, mixed>>, verified_math_questions: int, generator: string}|null */
    public function handle(Topic $topic, int $questionCount, int $gameCount): ?array
    {
        $subject = mb_strtolower(trim($topic->title));
        $subject = in_array($subject, ['divide', 'divition'], true) ? 'division' : $subject;
        if ($topic->isManuallyAuthored() || $topic->document !== null || ! in_array($subject, ['algebra', 'addition', 'division'], true)) {
            return null;
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($topic->short_description.' '.$topic->learning_objective)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $allowed = ['basic', 'basics', 'advance', 'advanced', 'topic', 'topics', 'of', 'in', 'to', 'mathematics', 'math', 'learn', 'learning', 'the', 'and', 'with', 'examples', 'worked', 'practice', 'introduction',
            ...match ($subject) {
                'addition' => ['addition', 'additon'],
                'division' => ['division', 'divide', 'divition'],
                default => ['algebra'],
            }];
        if ($words === [] || array_diff($words, $allowed) !== [] || ! array_intersect($words, ['basic', 'basics', 'advance', 'advanced', 'introduction'])) {
            return null;
        }
        $advanced = array_intersect($words, ['advance', 'advanced']) !== [];
        $units = $this->units($subject, $advanced);
        $questions = [];
        for ($index = 0; $index < $questionCount; $index++) {
            $questions[] = $this->question($subject, $advanced, $index);
        }
        $lessons = [];
        $concepts = [];
        foreach ($units as $index => [$title, $definition, $rule]) {
            $example = $this->question($subject, $advanced, $index);
            $practice = $this->question($subject, $advanced, $index + 3);
            $body = $definition."\n\nFormula or rule: ".$rule."\n\nWorked example\n".$example['prompt']."\n".$example['explanation']
                ."\n\nPractice and solution\n".$practice['prompt']."\n".$practice['explanation']
                ."\n\nCheck your reasoning\nWrite each intermediate step. Substitute results into the original expression or reverse addition using subtraction. State domain restrictions before canceling a factor. Compare each intermediate value with the worked solution, identify which operation justifies the next step, and explain why the other answers fail that check. Repeat the practice problem without looking at its solution. A correct final answer should follow from valid operations and satisfy all original conditions.";
            $lessons[] = ['lesson_id' => $index + 1, 'title' => $title, 'description' => $definition, 'content_markdown' => $body,
                'key_takeaways' => [$rule, 'Check the result against the original expression and its restrictions.']];
            $concepts[] = ['concept_name' => $title, 'definition' => $definition, 'example' => $example['prompt'].' '.$example['explanation'], 'importance' => $rule];
        }
        $cards = [];
        $pairs = [];
        $answers = [];
        for ($index = 100; count($cards) < $gameCount && $index < 100 + $gameCount * 20; $index++) {
            $question = $this->question($subject, $advanced, $index, game: true);
            $answer = $question['choices'][$question['answer']];
            if (in_array($answer, $answers, true)) {
                continue;
            }
            $answers[] = $answer;
            $id = count($cards) + 1;
            $cards[] = ['card_id' => $id, 'term' => $question['prompt'], 'definition' => $answer, 'hint' => $units[$index % 3][2]];
            $pairs[] = ['pair_id' => $id, 'item' => $question['prompt'], 'match' => $answer];
        }
        if (count($cards) !== $gameCount) {
            return null;
        }

        return ['concepts' => [['is_math' => true, 'main_topic' => ucfirst($subject), 'summary' => implode(' ', array_column($units, 1)),
            'key_concepts' => $concepts, 'common_misconceptions' => ['Preserve signs, place values, and domain restrictions.']]],
            'module' => ['lessons' => $lessons, 'mini_games' => ['flashcards' => $cards, 'matching_game' => $pairs]],
            'questions' => $questions, 'verified_math_questions' => count($questions), 'generator' => 'verified_math'];
    }

    /** @return list<array{string, string, string}> */
    private function units(string $subject, bool $advanced): array
    {
        if ($subject === 'division') {
            return [
                ['Dividing signed integers', 'Division finds the missing factor. Dividing numbers with different signs gives a negative quotient; numbers with the same sign give a positive quotient. A divisor must never be zero.', 'If b is nonzero, a ÷ b = q means b × q = a.'],
                ['Dividing decimals', 'Multiply the dividend and divisor by the same power of ten to make the divisor a whole number. This preserves their quotient. Check by multiplying the quotient by the original divisor.', '(a/100) ÷ (b/10) = a/(10b), for nonzero b.'],
                [$advanced ? 'Dividing fractions' : 'Equal groups and division',
                    $advanced ? 'To divide by a nonzero fraction, multiply by its reciprocal. Multiply numerators and denominators, then reduce by their greatest common divisor. Check by multiplying by the original divisor.' : 'Divide a total into equal groups. The quotient gives the amount in each group. Multiply the number of groups by the amount per group to check that the original total is recovered.',
                    $advanced ? '(a/b) ÷ (c/d) = (a × d)/(b × c), with b, c, and d nonzero.' : 'Total ÷ number of groups = amount per group, with a nonzero number of groups.'],
            ];
        }
        if ($subject === 'addition') {
            return [
                ['Adding signed integers', 'Combine signed quantities. For different signs, subtract the smaller magnitude from the larger and keep the sign of the larger magnitude.', 'For opposite signs, subtract magnitudes and keep the larger magnitude sign.'],
                ['Adding decimals', 'Align decimal points to preserve place values. Add from right to left and regroup when necessary. Check the answer using integer hundredths.', 'a/100 + b/100 = (a + b)/100.'],
                [$advanced ? 'Adding unlike fractions' : 'Adding whole numbers',
                    $advanced ? 'Rewrite fractions with a common denominator. Add numerators and reduce by their greatest common divisor.' : 'Align place values and add columns from right to left. Regroup ten units into one of the next place value.',
                    $advanced ? 'a/b + c/d = (ad + bc)/(bd), for nonzero b and d.' : 'Regroup whenever a column sum is ten or greater.'],
            ];
        }
        if ($advanced) {
            return [
                ['Factoring monic quadratics', 'Find two numbers whose sum is the coefficient of x and whose product is the constant. Verify the factors by expansion.', 'x² + (a + b)x + ab = (x + a)(x + b).'],
                ['Solving factorable quadratics', 'Factor an equation with zero on one side. A product is zero when at least one factor is zero. Solve each factor and check both roots.', '(x - r)(x - s) = 0 implies x = r or x = s.'],
                ['Simplifying rational expressions', 'Factor a difference of squares. Cancel a common factor only where it is nonzero. Keep the original domain restriction after simplifying.', '(x² - a²)/(x - a) = x + a, provided x ≠ a.'],
            ];
        }

        return [
            ['Combining like terms', 'Like terms have the same variable and exponent. Add their coefficients and keep the variable part unchanged.', 'ax + bx = (a + b)x.'],
            ['Solving linear equations', 'Undo addition first and multiplication second. Perform the same operation on both sides. Check the value by substitution.', 'If ax + b = c and a ≠ 0, then x = (c - b)/a.'],
            ['Evaluating expressions', 'Replace the variable with its assigned value. Evaluate powers before multiplication and multiplication before addition.', 'At x = n, evaluate ax² + b as a × n² + b.'],
        ];
    }

    /** @return array{type: string, prompt: string, choices: list<string>, answer: int, explanation: string} */
    private function question(string $subject, bool $advanced, int $index, bool $game = false): array
    {
        if ($subject === 'division') {
            return $this->divisionQuestion($advanced, $index, $game);
        }
        $a = $game ? 2 + $index % 7 : $index + 2;
        $b = $game ? 3 + intdiv($index, 7) % 9 : $index + 5;
        $kind = $index % 3;
        if ($subject === 'addition') {
            if ($kind === 0) {
                $left = -$a * 13;
                $right = $b * 7;
                $value = $left + $right;
                $prompt = "Calculate ({$left}) + {$right}.";
                $correct = (string) $value;
                $wrong = [(string) ($value - 1), (string) ($value + 1), (string) ($value + 10)];
                $explanation = "1. Compare magnitudes because the signs differ.\n2. Add the signed values: ({$left}) + {$right} = {$value}.\n3. Check: {$value} - {$right} = {$left}.";
            } elseif ($kind === 1) {
                $left = 123 + $a * 17;
                $right = 87 + $b * 11;
                $format = fn (int $number): string => number_format($number / 100, 2, '.', '');
                $prompt = 'Calculate '.$format($left).' + '.$format($right).'.';
                $correct = $format($left + $right);
                $wrong = [$format($left + $right - 10), $format($left + $right + 1), $format($left + $right + 100)];
                $explanation = '1. Align decimal points. 2. In hundredths, '.$left.' + '.$right.' = '.($left + $right).'. 3. Divide by 100: '.$correct.'. Check: '.$correct.' - '.$format($right).' = '.$format($left).'.';
            } elseif ($advanced) {
                $numerator = $a * 7 + $b * 3;
                $prompt = "Add {$a}/3 + {$b}/7. Simplify the answer.";
                $correct = $this->fraction($numerator, 21);
                $wrong = [$this->fraction($numerator + 1, 21), $this->fraction($numerator - 1, 21), $this->fraction($numerator + 7, 21)];
                $explanation = "1. Use denominator 21.\n2. The rewritten numerators add to {$a} × 7 + {$b} × 3 = {$numerator}.\n3. Reduce {$numerator}/21 to {$correct}. Multiplying the answer by 21 recovers {$numerator}.";
            } else {
                $left = $a * ($game ? 13 : 137);
                $right = $b * ($game ? 7 : 89);
                $prompt = "A library has {$left} books and receives {$right} more. How many books are there now?";
                $correct = (string) ($left + $right);
                $wrong = [(string) ($left + $right - 10), (string) ($left + $right + 1), (string) ($left + $right + 100)];
                $explanation = "1. Add the two quantities.\n2. {$left} + {$right} = {$correct}.\n3. Check: {$correct} - {$right} = {$left}.";
            }
        } elseif ($advanced) {
            $sum = $a + $b;
            $product = $a * $b;
            if ($kind === 0) {
                $prompt = "Factor x² + {$sum}x + {$product}.";
                $correct = "(x + {$a})(x + {$b})";
                $wrong = ["(x - {$a})(x - {$b})", '(x + '.($a + 1).')(x + '.$b.')', "x(x + {$sum})"];
                $explanation = "1. The numbers {$a} and {$b} add to {$sum} and multiply to {$product}.\n2. Write {$correct}.\n3. Expand: x² + ({$a} + {$b})x + {$a} × {$b}, the original polynomial.";
            } elseif ($kind === 1) {
                $prompt = "Solve x² - {$sum}x + {$product} = 0.";
                $correct = "x = {$a} or x = {$b}";
                $wrong = ['x = '.(-$a).' or x = '.(-$b), 'x = '.($a + 1).' or x = '.$b, "x = 0 or x = {$sum}"];
                $explanation = "1. Factor: (x - {$a})(x - {$b}) = 0.\n2. Set each factor to zero: {$correct}.\n3. Each root makes a factor zero, so both satisfy the original equation.";
            } else {
                $square = $a * $a;
                $prompt = "Simplify (x² - {$square})/(x - {$a}), where x ≠ {$a}.";
                $correct = "x + {$a}";
                $wrong = ["x - {$a}", "x² + {$a}", '2x'];
                $explanation = "1. Factor the numerator: (x - {$a})(x + {$a}).\n2. Cancel the nonzero factor x - {$a}.\n3. The answer is {$correct}, with x ≠ {$a}. Multiply by x - {$a} to recover the original numerator.";
            }
        } elseif ($kind === 0) {
            $prompt = "Simplify {$a}x + {$b}x.";
            $correct = ($a + $b).'x';
            $wrong = [($a * $b).'x', ($a + $b).'x²', ($a + $b + 1).'x'];
            $explanation = "1. Both terms contain x.\n2. Add coefficients: {$a} + {$b} = ".($a + $b).".\n3. Keep x unchanged: {$correct}. Substituting any x in both expressions gives equal values.";
        } elseif ($kind === 1) {
            $value = $a + 3;
            $result = $a * $value + $b;
            $prompt = "Solve {$a}x + {$b} = {$result}.";
            $correct = 'x = '.$value;
            $wrong = ['x = '.($value - 1), 'x = '.($value + 1), 'x = '.($value + 2)];
            $explanation = "1. Subtract {$b}: {$a}x = ".($result - $b).".\n2. Divide by {$a}: {$correct}.\n3. Check: {$a} × {$value} + {$b} = {$result}.";
        } else {
            $value = 2 + $index % 5;
            $answer = $a * $value * $value + $b;
            $prompt = "Evaluate {$a}x² + {$b} at x = {$value}.";
            $correct = (string) $answer;
            $wrong = [(string) ($answer - 1), (string) ($answer + 1), (string) ($answer + $a)];
            $explanation = "1. Substitute x = {$value}.\n2. Evaluate the square: {$value}² = ".($value * $value).".\n3. Multiply by {$a}, then add {$b}, obtaining {$correct}. Repeat in the stated order to check.";
        }
        $choices = $wrong;
        $answerIndex = $index % 4;
        array_splice($choices, $answerIndex, 0, [$correct]);

        return ['type' => 'multiple_choice', 'prompt' => $prompt, 'choices' => $choices, 'answer' => $answerIndex, 'explanation' => $explanation];
    }

    /** @return array{type: string, prompt: string, choices: list<string>, answer: int, explanation: string} */
    private function divisionQuestion(bool $advanced, int $index, bool $game): array
    {
        $divisor = 2 + $index % 7;
        $value = $game ? 2 + intdiv($index, 3) % 16 : $index + 2;
        if ($index % 3 === 0) {
            $dividend = -$divisor * $value;
            $prompt = "Calculate ({$dividend}) ÷ {$divisor}.";
            $correct = (string) -$value;
            $wrong = [(string) $value, (string) (-$value - 1), (string) (-$value + 1)];
            $explanation = '1. Divide magnitudes: '.abs($dividend)." ÷ {$divisor} = {$value}.\n2. Different signs give {$correct}.\n3. Check: {$correct} × {$divisor} = {$dividend}. The divisor is nonzero.";
        } elseif ($index % 3 === 1) {
            $dividend = number_format($divisor * $value / 100, 2, '.', '');
            $decimalDivisor = number_format($divisor / 10, 1, '.', '');
            $correct = number_format($value / 10, 1, '.', '');
            $prompt = "Calculate {$dividend} ÷ {$decimalDivisor}.";
            $wrong = [number_format(($value + 1) / 10, 1, '.', ''), number_format(($value - 1) / 10, 1, '.', ''), (string) $value];
            $explanation = '1. Multiply both numbers by 100: '.($divisor * $value).' ÷ '.($divisor * 10).".\n2. Divide to get {$correct}.\n3. Check: {$correct} × {$decimalDivisor} = {$dividend}. Scaling both inputs equally preserves the quotient.";
        } elseif ($advanced) {
            $prompt = "Divide {$value}/3 by {$divisor}/7. Simplify the answer.";
            $correct = $this->fraction($value * 7, 3 * $divisor);
            $wrong = [$this->fraction($value * 7 + 1, 3 * $divisor), $this->fraction($value * 7 - 1, 3 * $divisor), $this->fraction($value * 7 + 2, 3 * $divisor)];
            $explanation = "1. The divisor {$divisor}/7 is nonzero. Multiply by its reciprocal 7/{$divisor}.\n2. ({$value}/3) × (7/{$divisor}) = ".($value * 7).'/'.(3 * $divisor).".\n3. Reduce to {$correct}. Check by multiplying by {$divisor}/7 to recover {$value}/3.";
        } else {
            $dividend = $divisor * $value;
            $prompt = "Share {$dividend} books equally among {$divisor} groups. How many books does each group receive?";
            $correct = (string) $value;
            $wrong = [(string) ($value - 1), (string) ($value + 1), (string) ($value + 2)];
            $explanation = "1. Divide the total by the number of groups: {$dividend} ÷ {$divisor}.\n2. Each group receives {$correct} books.\n3. Check: {$divisor} × {$correct} = {$dividend}, so all books are shared equally.";
        }
        $answerIndex = $index % 4;
        array_splice($wrong, $answerIndex, 0, [$correct]);

        return ['type' => 'multiple_choice', 'prompt' => $prompt, 'choices' => $wrong, 'answer' => $answerIndex, 'explanation' => $explanation];
    }

    private function fraction(int $numerator, int $denominator): string
    {
        $left = abs($numerator);
        $right = $denominator;
        while ($right !== 0) {
            [$left, $right] = [$right, $left % $right];
        }
        $numerator = intdiv($numerator, $left);
        $denominator = intdiv($denominator, $left);

        return $denominator === 1 ? (string) $numerator : $numerator.'/'.$denominator;
    }
}
