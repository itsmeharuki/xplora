<?php

namespace App\Actions;

use App\Enums\QuestionType;
use App\Models\Topic;
use Illuminate\Validation\ValidationException;

class ValidateManualTopic
{
    public function handle(Topic $topic): void
    {
        $errors = [];
        $lesson = $topic->lesson()->with('sections')->first();
        if ($lesson === null || $lesson->sections->isEmpty() || $lesson->sections->contains(fn ($section): bool => trim($section->body) === '')) {
            $errors[] = 'Save a lesson with at least one complete section.';
        }
        $questions = $topic->evaluations()->first()?->questions()->with('choices')->get() ?? collect();
        if ($questions->count() < 10 || $questions->count() > 20) {
            $errors[] = 'Add 10 to 20 quiz questions before publishing.';
        }
        foreach ($questions as $question) {
            $valid = match ($question->type) {
                QuestionType::MultipleChoice => $question->choices->count() === 4
                    && $question->choices->where('is_correct', true)->count() === 1
                    && $question->choices->map(fn ($choice): string => mb_strtolower(trim($choice->label)))->unique()->count() === 4,
                QuestionType::Numeric => is_numeric($question->correct_answer),
                QuestionType::TrueFalse => in_array($question->correct_answer, ['true', 'false'], true),
                default => false,
            };
            if (! $valid || trim($question->prompt) === '' || trim($question->explanation ?? '') === '') {
                $errors[] = 'Every quiz question needs a valid answer and explanation.';
                break;
            }
        }
        $games = $topic->activities()->first()?->configuration['mini_games'] ?? [];
        foreach (['flashcards' => 'flashcards', 'matching_game' => 'matching pairs'] as $key => $label) {
            $count = count($games[$key] ?? []);
            if ($count < 10 || $count > 20) {
                $errors[] = 'Add 10 to 20 '.$label.' before publishing.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['status' => implode(' ', $errors)]);
        }
    }
}
