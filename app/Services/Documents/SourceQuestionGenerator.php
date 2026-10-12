<?php

namespace App\Services\Documents;

use App\Models\Topic;

class SourceQuestionGenerator
{
    /** @return list<array<string, mixed>> */
    public function generate(Topic $topic, int $limit): array
    {
        $topic->loadMissing('lesson.sections');
        if ($topic->lesson === null) {
            return [];
        }
        $sentences = [];
        $terms = [];
        $stop = array_flip(explode(' ', 'about after again also another because before being between both cannot chapter could each either every example first following from have into lesson more most must number other page part same second should since some such than that their them then there these they this those through topic under using very were what when where which while will with would your'));
        foreach ($topic->lesson->sections()->orderBy('order')->cursor() as $section) {
            $text = preg_replace('/\s+/u', ' ', $section->body) ?? $section->body;
            foreach (preg_split('/(?<=[.!?])\s+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
                $sentence = trim($sentence);
                if (mb_strlen($sentence) < 25 || mb_strlen($sentence) > 420) {
                    continue;
                }
                preg_match_all('/\b[\p{L}][\p{L}\-]{3,25}\b/u', $sentence, $matches);
                $words = array_values(array_filter(array_unique($matches[0]), fn (string $word): bool => ! isset($stop[mb_strtolower($word)])));
                if ($words === []) {
                    continue;
                }
                usort($words, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
                $sentences[] = ['text' => $sentence, 'answer' => $words[0]];
                foreach (array_slice($words, 0, 5) as $word) {
                    $terms[mb_strtolower($word)] = $word;
                }
            }
        }
        $questions = $this->arithmetic($topic, min(10, $limit));
        $seen = array_fill_keys(array_column($questions, 'prompt'), true);
        $pool = array_values($terms);
        $count = count($sentences);
        if ($count === 0) {
            return $this->arithmetic($topic, $limit);
        }
        $sample = min($limit - count($questions), $count);
        for ($index = 0; $index < $sample; $index++) {
            $sentence = $sentences[(int) floor($index * $count / $sample)];
            $answer = $sentence['answer'];
            $distractors = array_values(array_filter($pool, fn (string $word): bool => mb_strtolower($word) !== mb_strtolower($answer)));
            if ($distractors === []) {
                continue;
            }
            $blank = preg_replace('/\b'.preg_quote($answer, '/').'\b/u', '____', $sentence['text'], 1);
            $prompt = 'Complete the sentence from your module: '.$blank;
            if (isset($seen[$prompt])) {
                continue;
            }
            $seen[$prompt] = true;
            $choices = [$answer, ...array_slice($distractors, ($index * 3) % max(1, count($distractors) - 2), 3)];
            $questions[] = ['type' => 'multiple_choice', 'prompt' => $prompt, 'choices' => $choices, 'answer' => 0,
                'explanation' => 'Source passage: '.$sentence['text']];
        }
        foreach ($this->arithmetic($topic, $limit) as $question) {
            if (count($questions) >= $limit) {
                break;
            }
            if (! isset($seen[$question['prompt']])) {
                $questions[] = $question;
                $seen[$question['prompt']] = true;
            }
        }

        return $questions;
    }

    /** @return list<array<string, mixed>> */
    private function arithmetic(Topic $topic, int $limit): array
    {
        $questions = [];
        $seen = [];
        foreach ($topic->lesson->sections()->orderBy('order')->cursor() as $section) {
            preg_match_all('/(?<![\p{L}\d])(-?\d+(?:\.\d+)?)\s*([+*×÷\/\-])\s*(-?\d+(?:\.\d+)?)\s*=\s*(-?\d+(?:\.\d+)?)(?![\p{L}\d])/u', $section->body, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $left = (float) $match[1];
                $right = (float) $match[3];
                $answer = (float) $match[4];
                $result = match ($match[2]) {
                    '+' => $left + $right, '-' => $left - $right, '*', '×' => $left * $right,
                    '/', '÷' => $right !== 0.0 ? $left / $right : null,
                };
                if ($result === null || ! is_finite($result) || abs($result - $answer) > 0.000001) {
                    continue;
                }
                $prompt = 'Calculate the module example: '.$match[1].' '.$match[2].' '.$match[3].' = ?';
                if (isset($seen[$prompt])) {
                    continue;
                }
                $questions[] = ['type' => 'numeric', 'prompt' => $prompt, 'answer' => $match[4], 'explanation' => 'Module example: '.$match[0]];
                $seen[$prompt] = true;
                if (count($questions) >= $limit) {
                    return $questions;
                }
            }
        }

        return $questions;
    }
}
