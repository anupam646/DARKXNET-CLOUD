<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'provider',
        'event_id',
        'payload_sha256',
        'verification_method',
        'verified_at',
        'processing_status',
        'received_at',
        'processed_at',
        'failure_code',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
