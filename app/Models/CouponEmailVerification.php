<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponEmailVerification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_sent_at' => 'datetime',
            'verified_at' => 'datetime', 'consumed_at' => 'datetime',
            'attempts' => 'integer', 'resend_count' => 'integer'];
    }

    public function checkoutAttempt(): BelongsTo
    {
        return $this->belongsTo(CheckoutAttempt::class);
    }
}
