<?php

namespace App\Services\Ai;

use App\Models\Topic;
use Illuminate\Support\Str;

class VerifiedCurriculumExamQuestions
{
    public const VERSION = 'grade10-exam-v1';

    /** @return list<array{type: string, prompt: string, choices: list<string>, answer: int, explanation: string}> */
    public function generate(Topic $topic, int $limit): array
    {
        $activity = $topic->publishedActivity();
        if (! $topic->isManuallyAuthored() || ($activity?->configuration['curriculum_source'] ?? null) !== '[G10] Mathematics (1).pdf') {
            return [];
        }
        $termNumber = $activity->configuration['curriculum_term'] ?? 0;
        $module = collect(GradeTenMathematicsContent::curriculum()[$termNumber] ?? [])
            ->first(fn (array $module): bool => Str::slug($module['title']) === $topic->slug
                && $module['title'] === $topic->title && $module['objective'] === $topic->learning_objective);
        $lesson = $topic->publishedLesson();
        if ($module === null || $lesson === null || $topic->term?->slug !== 'term-'.$termNumber
            || $lesson->sections->firstWhere('title', 'Understand the concept')?->body !== $module['concept']
            || $lesson->sections->firstWhere('title', 'A method you can follow')?->body !== $module['method']) {
            return [];
        }
        $questions = [];
        for ($index = 0; $index < $limit; $index++) {
            $first = GradeTenMathematicsContent::exercise($module['key'], 36 + ($index % 40));
            $second = GradeTenMathematicsContent::exercise($module['key'], 36 + (($index + 7) % 40));
            $wrongFirst = collect($first['options'])->first(fn (string $option): bool => $option !== $first['answer']);
            $wrongSecond = collect($second['options'])->first(fn (string $option): bool => $option !== $second['answer']);
            $choices = [
                'A: '.$first['answer'].'; B: '.$second['answer'],
                'A: '.$wrongFirst.'; B: '.$second['answer'],
                'A: '.$first['answer'].'; B: '.$wrongSecond,
                'A: '.$wrongFirst.'; B: '.$wrongSecond,
            ];
            $offset = $index % 4;
            $choices = [...array_slice($choices, $offset), ...array_slice($choices, 0, $offset)];
            $questions[] = ['type' => 'multiple_choice',
                'prompt' => "Solve both cases and choose the correct pair of results.\nCase A: ".$first['prompt']."\nCase B: ".$second['prompt'],
                'choices' => $choices, 'answer' => (4 - $offset) % 4,
                'explanation' => 'Case A: '.$first['explanation']."\nCase B: ".$second['explanation']];
        }

        return $questions;
    }
}
