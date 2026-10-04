<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Registra un movimiento inmutable en la bitácora de auditoría.
     */
    public static function record(
        int $businessId,
        ?int $actorId,
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ip = null,
    ): AuditLog {
        return AuditLog::create([
            'business_id' => $businessId,
            'actor_id' => $actorId,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip' => $ip,
        ]);
    }
}
