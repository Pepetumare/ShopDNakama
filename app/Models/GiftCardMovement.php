<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftCardMovement extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_delta' => 'integer', 'balance_after' => 'integer', 'details' => 'array', 'created_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(GiftCardSale::class, 'gift_card_sale_id');
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(GiftCardRedemption::class, 'gift_card_redemption_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
