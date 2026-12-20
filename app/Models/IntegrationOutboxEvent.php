<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_type
 * @property string $aggregate_type
 * @property int $aggregate_id
 * @property string $idempotency_key
 * @property string $correlation_id
 * @property string $target_url
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int $max_attempts
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $next_retry_at
 * @property \Illuminate\Support\Carbon|null $sent_at
 */
class IntegrationOutboxEvent extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'event_type',
        'aggregate_type',
        'aggregate_id',
        'idempotency_key',
        'correlation_id',
        'target_url',
        'payload',
        'status',
        'attempts',
        'max_attempts',
        'last_error',
        'next_retry_at',
        'sent_at',
    ];

    protected $casts = [
        'aggregate_id' => 'integer',
        'payload' => 'array',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'next_retry_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    /**
     * Scope events eligible for dispatch.
     */
    public function scopeReadyToDispatch($query)
    {
        return $query->where('status', self::STATUS_PENDING)
            ->where(function ($sub) {
                $sub->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            });
    }
}
