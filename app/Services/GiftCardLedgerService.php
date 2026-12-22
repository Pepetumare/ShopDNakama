<?php

namespace App\Services;

use App\Models\GiftCard;
use RuntimeException;

class GiftCardLedgerService
{
    public function summary(GiftCard $card): array
    {
        $balance = (int) $card->movements()->sum('amount_delta');
        $reserved = (int) $card->redemptions()
            ->whereIn('status', ['reserved', 'review_required'])
            ->sum('amount_reserved');

        if ($balance < 0 || $reserved < 0 || $reserved > $balance) {
            throw new RuntimeException('El saldo de la Gift Card requiere revisión financiera.');
        }

        return [
            'activated' => (int) $card->movements()->where('type', 'activation')->sum('amount_delta'),
            'balance' => $balance,
            'reserved' => $reserved,
            'available' => $balance - $reserved,
        ];
    }
}
