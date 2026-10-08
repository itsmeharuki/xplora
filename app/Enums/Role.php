<?php

namespace App\Enums;

enum Role: string
{
    case Student = 'student';
    case Teacher = 'teacher';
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

    /** Teachers review their own classes; they do not author content. */
    public function isTeacher(): bool
    {
        return $this === self::Teacher;
    }

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Teacher => 'Teacher',
            self::ContentAdmin => 'Content Administrator',
            self::SystemAdmin => 'System Administrator',
        };
    }
}
