<?php

namespace Tests\Feature;

use App\Services\Ai\VerifiedMathQuestions;
use Tests\TestCase;

class VerifiedMathQuestionsTest extends TestCase
{
    public function test_finishes_only_the_last_few_linear_equation_questions_with_checked_answers(): void
    {
        $questions = app(VerifiedMathQuestions::class)->generate($this->linearConcepts(), $this->existing(18), 20);

        $this->assertCount(2, $questions);
        foreach ($questions as $question) {
            preg_match('/(\d+)x \+ (\d+) = (\d+)/', $question['prompt'], $match);
            $answer = (int) substr($question['choices'][$question['answer']], 4);
            $this->assertSame((int) $match[3], (int) $match[1] * $answer + (int) $match[2]);
            $this->assertSame(4, count(array_unique($question['choices'])));
            $this->assertStringContainsString('Check:', $question['explanation']);
        }
    }

    public function test_cannot_invent_questions_for_untaught_skills_or_replace_an_unfinished_quiz(): void
    {
        $generator = app(VerifiedMathQuestions::class);
        $this->assertSame([], $generator->generate([['key_concepts' => [['concept_name' => 'Triangles']]]], $this->existing(18), 20));
        $this->assertSame([], $generator->generate($this->linearConcepts(), $this->existing(10), 12));
        $this->assertSame([], $generator->generate($this->linearConcepts(), $this->existing(20), 50));
    }

    public function test_addition_fallback_completes_twenty_distinct_checked_items_for_taught_skills(): void
    {
        $concepts = [['main_topic' => 'Advanced Addition', 'key_concepts' => [
            ['concept_name' => 'Multi-digit Addition'], ['concept_name' => 'Integer Addition'], ['concept_name' => 'Decimal Addition'],
        ]]];
        $questions = app(VerifiedMathQuestions::class)->generate($concepts, [], 20);
        $this->assertCount(20, $questions);
        $this->assertCount(20, array_unique(array_column($questions, 'prompt')));
        foreach ($questions as $question) {
            preg_match_all('/-?\d+(?:\.\d+)?/', $question['prompt'], $matches);
            $left = (int) round((float) $matches[0][0] * 100);
            $right = (int) round((float) $matches[0][1] * 100);
            $answer = (int) round((float) $question['choices'][$question['answer']] * 100);
            $this->assertSame($left + $right, $answer);
            $this->assertCount(4, array_unique($question['choices']));
            $this->assertStringContainsString('Check using subtraction:', $question['explanation']);
        }
    }

    public function test_addition_fallback_cannot_generate_untaught_integer_or_decimal_questions(): void
    {
        $generator = app(VerifiedMathQuestions::class);
        $this->assertSame([], $generator->generate([['main_topic' => 'Vector Addition', 'key_concepts' => [['concept_name' => 'Vector Addition']]]], [], 20));
        $concepts = [['main_topic' => 'Addition', 'key_concepts' => [['concept_name' => 'Basic Addition']]]];
        $questions = $generator->generate($concepts, $this->existing(14), 20);
        $this->assertCount(6, $questions);
        foreach ($questions as $question) {
            $this->assertDoesNotMatchRegularExpression('/\d\.\d|starts at -/', $question['prompt']);
        }
    }

    public function test_skips_existing_questions(): void
    {
        $existing = $this->existing(18);
        $existing[0]['prompt'] = "Solve for x:\n6x + 19 = 49";
        $questions = app(VerifiedMathQuestions::class)->generate($this->linearConcepts(), $existing, 20);
        $this->assertCount(2, $questions);
        $this->assertNotContains($existing[0]['prompt'], array_column($questions, 'prompt'));
    }

    private function linearConcepts(): array
    {
        return [['key_concepts' => [['concept_name' => 'Solving Linear Equations']]]];
    }

    private function existing(int $count): array
    {
        return array_map(fn (int $index): array => ['prompt' => 'Existing question '.$index], range(1, $count));
    }
}
