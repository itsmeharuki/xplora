<?php

namespace App\Enums;

enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case TrueFalse = 'true_false';
    case Numeric = 'numeric';
    case Matching = 'matching';
    case Ordering = 'ordering';

    public function label(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Multiple choice',
            self::TrueFalse => 'True / False',
            self::Numeric => 'Numeric answer',
            self::Matching => 'Matching',
            self::Ordering => 'Ordering',
        };
    }

    public function usesChoices(): bool
    {
        return $this === self::MultipleChoice;
    }
}
