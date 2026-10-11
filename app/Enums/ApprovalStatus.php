<?php

namespace App\Enums;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function signInMessage(): string
    {
        return match ($this) {
            self::Pending => 'Your account is pending admin approval. You can sign in once it is accepted.',
            self::Rejected => 'Your registration was rejected. Please contact an admin.',
            self::Approved => 'Your account is active.',
        };
    }
}
