<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Models\GiftCardRedemption;
use App\Services\GiftCardOperationsService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GiftCardOperationsController extends Controller
{
    public function activate(Request $request, GiftCard $card, GiftCardOperationsService $operations)
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'debit', 'transfer'])],
            'atom_reference' => ['required', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
            'observation' => ['nullable', 'string', 'max:500'],
            'verified_in_atom' => ['accepted'],
        ]);
        $operations->activate($card, $data, (int) $request->user()->id);

        return to_route('housekeeping.gift-cards.cards.show', $card)->with('status', 'Venta registrada y Gift Card activada. Housekeeping no procesa el cobro.');
    }

    public function block(Request $request, GiftCard $card, GiftCardOperationsService $operations)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'confirm' => ['accepted']]);
        $operations->block($card, (int) $request->user()->id, $data['reason']);

        return to_route('housekeeping.gift-cards.cards.show', $card)->with('status', 'Gift Card bloqueada; el cambio quedó auditado.');
    }

    public function unblock(Request $request, GiftCard $card, GiftCardOperationsService $operations)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'confirm' => ['accepted']]);
        $operations->unblock($card, (int) $request->user()->id, $data['reason']);

        return to_route('housekeeping.gift-cards.cards.show', $card)->with('status', 'Gift Card desbloqueada; el cambio quedó auditado.');
    }

    public function reserve(Request $request, GiftCard $card, GiftCardOperationsService $operations)
    {
        $data = $request->validate([
            'sale_total' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $redemption = $operations->reservePhysical($card, (int) $data['sale_total'], $data['idempotency_key'], (int) $request->user()->id);
        $request->session()->put('gift_cards.scan_card_uuid', $card->uuid);
        $request->session()->put('gift_cards.redemption_uuid', $redemption->uuid);

        return to_route('housekeeping.gift-cards.scan')->with('status', 'Saldo reservado. La reserva no es un canje hasta que se confirme la venta.');
    }

    public function confirm(Request $request, GiftCardRedemption $redemption, GiftCardOperationsService $operations)
    {
        $data = $request->validate([
            'atom_reference' => ['required', 'string', 'max:100'],
            'complementary_payment_method' => ['nullable', Rule::in(['cash', 'debit', 'transfer'])],
            'verified_in_atom' => ['accepted'],
        ]);
        $redemption = $operations->confirmPhysical($redemption, $data, (int) $request->user()->id);
        $request->session()->put('gift_cards.scan_card_uuid', $redemption->card->uuid);
        $request->session()->put('gift_cards.redemption_uuid', $redemption->uuid);

        return to_route('housekeeping.gift-cards.scan')->with('status', 'Aplicación de Gift Card registrada. La conciliación con ATOM sigue pendiente de revisión.');
    }

    public function release(Request $request, GiftCardRedemption $redemption, GiftCardOperationsService $operations)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'verified_not_sold' => ['accepted'],
        ]);
        $redemption = $operations->releaseReservation($redemption, (int) $request->user()->id, $data['reason'], true);
        $request->session()->put('gift_cards.scan_card_uuid', $redemption->card->uuid);
        $request->session()->put('gift_cards.redemption_uuid', $redemption->uuid);

        return to_route('housekeeping.gift-cards.scan')->with('status', 'Reserva liberada según la verificación registrada.');
    }
}
