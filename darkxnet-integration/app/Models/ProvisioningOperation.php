<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProvisioningOperation extends Model
{
    protected $fillable = [
        'service_mapping_id',
        'idempotency_key',
        'provider',
        'operation',
        'status',
        'attempts',
        'max_attempts',
        'next_attempt_at',
        'started_at',
        'completed_at',
        'error_code',
        'provider_reference',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function serviceMapping(): BelongsTo
    {
        return $this->belongsTo(ServiceMapping::class);
    }
}
