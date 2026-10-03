<?php

namespace App\Enums;

enum ActivityType: string
{
    case NumberMatch = 'number_match';

    public function label(): string
    {
        return match ($this) {
            self::NumberMatch => 'Number Match',
        };
    }
}
