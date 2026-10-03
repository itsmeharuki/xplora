<?php

namespace App\Enums;

enum Role: string
{
    case Student = 'student';
    case ContentAdmin = 'content_admin';
    case SystemAdmin = 'system_admin';

    public function canManageContent(): bool
    {
        return $this === self::ContentAdmin || $this === self::SystemAdmin;
    }

    public function canManageSystem(): bool
    {
        return $this === self::SystemAdmin;
    }

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::ContentAdmin => 'Content Administrator',
            self::SystemAdmin => 'System Administrator',
        };
    }
}
