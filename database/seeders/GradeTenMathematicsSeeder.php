<?php

namespace Database\Seeders;

use App\Actions\ValidateManualTopic;
use App\Enums\ContentStatus;
use App\Models\Term;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class GradeTenMathematicsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach ($this->curriculum() as $termNumber => $modules) {
                $term = Term::firstOrCreate(['slug' => 'term-'.$termNumber], [
                    'name' => 'Term '.$termNumber, 'order' => $termNumber,
                    'description' => 'Grade 10 Mathematics — Term '.$termNumber.'. Aligned with the Three-Term Budget of Work, updated April 8, 2026.',
                    'status' => ContentStatus::Published,
                ]);
                foreach ($modules as $index => $module) {
                    $slug = Str::slug($module['title']);
                    if ($term->topics()->where('slug', $slug)->exists()) {
                        continue;
                    }
                    $topic = $term->topics()->create([
                        'title' => $module['title'], 'slug' => $slug, 'order' => $index + 1,
                        'short_description' => $module['overview'], 'learning_objective' => $module['objective'],
                        'estimated_minutes' => 1, 'authoring_mode' => 'manual', 'status' => ContentStatus::Draft,
                    ]);
                    $lesson = $topic->lessons()->create([
                        'title' => $module['title'], 'introduction' => $module['overview'],
                        'status' => ContentStatus::Published, 'order' => 0,
                    ]);
                    $examples = [];
                    foreach ([0, 31, 32] as $number) {
                        $example = $this->exercise($module['key'], $number);
                        $examples[] = '**Problem:** '.$example['prompt']."\n\n**Solution:** ".$example['explanation']."\n\n**Answer:** ".$example['answer'];
                    }
                    $practice = [];
                    foreach ([33, 34, 35] as $number) {
                        $exercise = $this->exercise($module['key'], $number);
                        $practice[] = '**Try:** '.$exercise['prompt']."\n\n**Check your reasoning:** ".$exercise['explanation'];
                    }
                    $sections = [
                        ['Overview and learning goals', $module['overview']."\n\nBy the end of this module, you should be able to: ".$module['objective']."\n\nCurriculum alignment: Grade 10 Mathematics, Term ".$termNumber.', Week '.$module['week'].', '.$module['domain'].'. Source: [G10] Mathematics (1).pdf, Three-Term Budget of Work, updated April 8, 2026. The worked examples and practice below are supplementary teaching material aligned to these competencies.'],
                        ['Understand the concept', $module['concept']],
                        ['A method you can follow', $module['method']],
                        ['Worked examples: follow every step', implode("\n\n---\n\n", $examples)],
                        ['Common mistakes and self-checks', $module['mistake']."\n\nBefore accepting an answer, identify what the question asks for, check that every operation is allowed, and substitute or compare with the original conditions. State any units and the rounding rule. Explain why your answer fits the diagram, data, or model instead of relying on the final number alone."],
                        ['Guided practice and reflection', implode("\n\n---\n\n", $practice)."\n\n**Reflect in your notes:** Explain the main rule in your own words. Choose one worked example and solve it again without looking. Record an error you avoided and explain how you checked your result. When you are ready, use this topic’s discovery cards and Arcade or Survival practice before taking its quiz."],
                    ];
                    foreach ($sections as $order => [$title, $body]) {
                        $lesson->sections()->create(compact('title', 'body', 'order'));
                    }
                    $evaluation = $topic->evaluations()->create([
                        'title' => $module['title'].' quiz', 'passing_score' => 60, 'status' => ContentStatus::Published,
                        'generator' => 'manual', 'instructions' => 'Solve each problem using the method taught in this module. Values requiring rounding state the precision. Review the explanation after submitting.',
                    ]);
                    for ($number = 1; $number <= 20; $number++) {
                        $exercise = $this->exercise($module['key'], $number);
                        $question = $topic->questions()->create([
                            'type' => 'multiple_choice', 'prompt' => $exercise['prompt'], 'explanation' => $exercise['explanation'],
                            'points' => 1, 'status' => ContentStatus::Published, 'assessment_only' => false,
                        ]);
                        foreach ($exercise['options'] as $order => $label) {
                            $question->choices()->create(['label' => $label, 'value' => (string) $order, 'is_correct' => $label === $exercise['answer'], 'order' => $order]);
                        }
                        $evaluation->questions()->attach($question->id, ['order' => $number - 1, 'points' => 1]);
                    }
                    $rounds = $cards = $pairs = [];
                    for ($number = 21; $number <= 30; $number++) {
                        $exercise = $this->exercise($module['key'], $number);
                        $rounds[] = ['type' => 'multiple_choice', ...$exercise];
                        $cards[] = ['card_id' => $number - 20, 'term' => $exercise['prompt'], 'definition' => $exercise['explanation'], 'hint' => $module['hint']];
                        $pairs[] = ['pair_id' => $number - 20, 'item' => $exercise['prompt'], 'match' => $exercise['explanation']];
                    }
                    $topic->activities()->create([
                        'title' => $module['title'].' practice', 'type' => 'mixed', 'status' => ContentStatus::Published,
                        'instructions' => 'Use the discovery cards to review, then play Arcade or Survival. Each wave applies this topic’s own mathematics. Read the explanation to check your method.',
                        'points' => 10, 'order' => 0, 'configuration' => [
                            'generator' => 'manual', 'curriculum_source' => '[G10] Mathematics (1).pdf',
                            'curriculum_term' => $termNumber, 'curriculum_week' => $module['week'],
                            'passing_percentage' => 60, 'rounds' => $rounds,
                            'mini_games' => ['flashcards' => $cards, 'matching_game' => $pairs],
                        ],
                    ]);
                    app(ValidateManualTopic::class)->handle($topic);
                    $topic->update(['status' => ContentStatus::Published]);
                }
            }
        });
    }

    /** @return array<int, list<array<string, string>>> */
    public function curriculum(): array
    {
        return GradeTenMathematicsContent::curriculum();
    }

    /** @return array{prompt: string, answer: string, options: list<string>, explanation: string} */
    public function exercise(string $key, int $number): array
    {
        $exercise = GradeTenMathematicsContent::exercise($key, $number);
        if (count($exercise['options']) !== 4 || count(array_unique($exercise['options'])) !== 4 || ! in_array($exercise['answer'], $exercise['options'], true)) {
            throw new RuntimeException('Invalid curriculum exercise: '.$key.' / '.$number);
        }

        return $exercise;
    }
}
