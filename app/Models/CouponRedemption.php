<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CouponRedemption extends Model
{
    public const RESERVED = 'reserved';

    public const CONSUMED = 'consumed';

    public const RELEASED = 'released';

    public const REVIEW_REQUIRED = 'review_required';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reserved_at' => 'datetime', 'confirmed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function checkoutAttempt(): BelongsTo
    {
        return $this->belongsTo(CheckoutAttempt::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CouponRedemptionEvent::class, 'coupon_redemption_id')->orderBy('id');
    }
}
