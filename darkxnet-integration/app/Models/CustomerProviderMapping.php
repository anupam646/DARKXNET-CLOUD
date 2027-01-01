<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerProviderMapping extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'external_customer_id',
        'verification_method',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
