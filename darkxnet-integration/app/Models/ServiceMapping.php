<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceMapping extends Model
{
    protected $fillable = [
        'user_id',
        'billing_provider',
        'billing_service_id',
        'provider',
        'provider_resource_id',
        'status',
        'metadata',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provisioningOperations(): HasMany
    {
        return $this->hasMany(ProvisioningOperation::class);
    }
}
