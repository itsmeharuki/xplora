<?php

namespace Tests\Unit;

use App\Support\AnswerGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class AnswerGraderTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_numeric_answers_are_graded_with_tolerance(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $question = $this->makeNumericQuestion($topic, '3');

        $this->assertTrue(AnswerGrader::isCorrect($question, '3'));
        $this->assertTrue(AnswerGrader::isCorrect($question, 3.0));
        $this->assertFalse(AnswerGrader::isCorrect($question, '4'));
        $this->assertFalse(AnswerGrader::isCorrect($question, 'abc'));
        $this->assertFalse(AnswerGrader::isCorrect($question, null));
    }

    public function test_multiple_choice_answers_are_graded_by_choice_id(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $question = $this->makeChoiceQuestion($topic, [
            ['label' => 'x = 4', 'value' => '4', 'correct' => false],
            ['label' => 'x = 14', 'value' => '14', 'correct' => true],
        ]);

        $correctId = $question->choices()->where('is_correct', true)->value('id');
        $wrongId = $question->choices()->where('is_correct', false)->value('id');

        $this->assertTrue(AnswerGrader::isCorrect($question, $correctId));
        $this->assertFalse(AnswerGrader::isCorrect($question, $wrongId));
        $this->assertFalse(AnswerGrader::isCorrect($question, null));
    }

    public function test_true_false_answers_accept_boolean_variants(): void
    {
        $topic = $this->makeTopic($this->makeTerm());
        $question = $this->makeTrueFalseQuestion($topic, 'true');

        $this->assertTrue(AnswerGrader::isCorrect($question, 'true'));
        $this->assertTrue(AnswerGrader::isCorrect($question, '1'));
        $this->assertFalse(AnswerGrader::isCorrect($question, 'false'));
        $this->assertFalse(AnswerGrader::isCorrect($question, ''));
    }
}
