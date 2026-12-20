<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property string $endpoint
 * @property string $correlation_id
 * @property int $response_status
 * @property array<string, mixed> $response_body
 * @property \Illuminate\Support\Carbon $processed_at
 */
class IntegrationIdempotencyKey extends Model
{
    protected $fillable = [
        'idempotency_key',
        'endpoint',
        'correlation_id',
        'response_status',
        'response_body',
        'processed_at',
    ];

    protected $casts = [
        'response_status' => 'integer',
        'response_body' => 'array',
        'processed_at' => 'datetime',
    ];
}
