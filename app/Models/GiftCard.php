<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GiftCard extends Model
{
    protected $guarded = ['id', 'code_ciphertext', 'code_digest'];

    protected function casts(): array
    {
        return ['face_value' => 'integer', 'activated_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(GiftCardBatch::class, 'batch_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(GiftCardTemplate::class, 'template_id');
    }

    public function linkedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_user_id');
    }

    public function adminEvents(): HasMany
    {
        return $this->hasMany(GiftCardAdminEvent::class, 'gift_card_id');
    }

    public function sale(): HasOne
    {
        return $this->hasOne(GiftCardSale::class, 'gift_card_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(GiftCardMovement::class, 'gift_card_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(GiftCardRedemption::class, 'gift_card_id');
    }
}
