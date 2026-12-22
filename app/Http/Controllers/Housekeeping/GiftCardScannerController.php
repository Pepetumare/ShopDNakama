<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardRedemption;
use App\Services\GiftCardCodeService;
use App\Services\GiftCardLedgerService;
use Illuminate\Http\Request;

class GiftCardScannerController extends Controller
{
    public function scan(Request $request, GiftCardLedgerService $ledger)
    {
        $uuid = $request->session()->pull('gift_cards.scan_card_uuid');
        $card = is_string($uuid)
            ? GiftCard::with(['batch', 'template', 'sale.operator'])->where('uuid', $uuid)->first()
            : null;
        $summary = $card ? $ledger->summary($card) : null;
        $movements = $card
            ? $card->movements()->with(['operator', 'sale', 'redemption'])->latest('id')->limit(10)->get()
            : collect();
        $redemptionUuid = $request->session()->pull('gift_cards.redemption_uuid');
        $redemption = $card && is_string($redemptionUuid)
            ? GiftCardRedemption::with(['reserver', 'confirmer', 'releaser'])->where('gift_card_id', $card->id)->where('uuid', $redemptionUuid)->first()
            : null;

        return view('housekeeping.gift-cards.scan', [
            'card' => $card,
            'summary' => $summary,
            'movements' => $movements,
            'redemption' => $redemption,
            'redemptionEnabled' => (bool) config('gift_cards.physical_redemption_enabled', false),
            'digitalRedemptionEnabled' => (bool) config('gift_cards.digital_redemption_enabled', false),
        ]);
    }

    public function lookup(Request $request, GiftCardCodeService $codes)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $input = trim($data['code']);
        if (preg_match('/\ASDN-GC:/i', $input)) {
            $input = substr($input, strlen('SDN-GC:'));
        }
        $normalized = $codes->normalize($input);
        $card = $normalized === '' ? null : GiftCard::where('code_digest', $codes->digest($normalized))->first();

        if (! $card) {
            return to_route('housekeeping.gift-cards.scan')->with('gift-card-scan-error', 'No fue posible consultar la Gift Card. Verifica el código e inténtalo nuevamente.');
        }

        $request->session()->put('gift_cards.scan_card_uuid', $card->uuid);
        GiftCardAdminEvent::create([
            'gift_card_batch_id' => $card->batch_id,
            'gift_card_id' => $card->id,
            'actor_id' => $request->user()->id,
            'event' => 'gift_card_scanned_or_looked_up',
            'details' => ['method' => str_starts_with(strtoupper($data['code']), 'SDN-GC:') ? 'qr' : 'manual'],
            'created_at' => now(),
        ]);

        return to_route('housekeeping.gift-cards.scan');
    }
}
