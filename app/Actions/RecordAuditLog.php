<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Records an administrative action for auditing.
 */
class RecordAuditLog
{
    public function handle(User $actor, string $action, ?string $targetType = null, ?int $targetId = null, array $metadata = []): AuditLog
    {
        return AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
