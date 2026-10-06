<?php

namespace App\Enums;

enum ActivityType: string
{
    case NumberMatch = 'number_match';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::NumberMatch => 'Number Match',
            self::Mixed => 'Topic Challenge',
        };
    }

    public function isDynamic(): bool
    {
        return $this === self::Mixed;
    }
}
