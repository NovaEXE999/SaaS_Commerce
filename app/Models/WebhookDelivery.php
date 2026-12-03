<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de una entrega de webhook hacia n8n.
 *
 * @property string $event
 * @property string $idempotency_key
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 */
class WebhookDelivery extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'event',
        'idempotency_key',
        'payload',
        'status',
        'attempts',
        'response_status',
        'last_error',
        'last_attempt_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'response_status' => 'integer',
            'last_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }
}
