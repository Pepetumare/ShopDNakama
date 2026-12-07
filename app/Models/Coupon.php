<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $fillable = ['code', 'discount_percent', 'max_uses', 'is_active', 'starts_at', 'expires_at'];

    protected function casts(): array
    {
        return ['discount_percent' => 'integer', 'max_uses' => 'integer', 'is_active' => 'boolean',
            'starts_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function adminEvents(): HasMany
    {
        return $this->hasMany(CouponAdminEvent::class)->latest('id');
    }
}
