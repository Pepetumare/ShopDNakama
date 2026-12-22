<?php

namespace App\Services;

use App\Models\GiftCard;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardMovement;
use App\Models\GiftCardRedemption;
use App\Models\GiftCardSale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GiftCardOperationsService
{
    public function __construct(private readonly GiftCardLedgerService $ledger) {}

    public function activate(GiftCard $card, array $data, int $operatorId): GiftCardSale
    {
        abort_unless($data['verified_in_atom'] ?? false, 422, 'Confirma que revisaste la venta en ATOM antes de activar.');

        return DB::transaction(function () use ($card, $data, $operatorId): GiftCardSale {
            $lockedCard = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            $existingRequest = GiftCardSale::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existingRequest) {
                abort_unless($this->sameSaleRequest($existingRequest, $lockedCard, $data, $operatorId), 409, 'La solicitud ya fue utilizada con otros datos.');

                return $existingRequest;
            }

            abort_unless($lockedCard->status === 'generated', 409, 'La Gift Card ya no está pendiente de activación.');
            abort_unless(! $lockedCard->sale()->exists(), 409, 'La Gift Card ya tiene una venta registrada.');

            $now = now();
            $sale = GiftCardSale::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $lockedCard->id,
                'amount' => (int) $lockedCard->face_value,
                'payment_method' => $data['payment_method'],
                'atom_reference' => trim($data['atom_reference']),
                'sold_at' => $now,
                'operator_id' => $operatorId,
                'idempotency_key' => $data['idempotency_key'],
                'observation' => $data['observation'] ?? null,
                'reconciliation_status' => 'operator_verified',
            ]);

            GiftCardMovement::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $lockedCard->id,
                'gift_card_sale_id' => $sale->id,
                'type' => 'activation',
                'amount_delta' => (int) $lockedCard->face_value,
                'balance_after' => (int) $lockedCard->face_value,
                'reference' => $sale->atom_reference,
                'payment_method' => $sale->payment_method,
                'reconciliation_status' => 'operator_verified',
                'idempotency_key' => 'sale:'.$sale->uuid.':activation',
                'operator_id' => $operatorId,
                'details' => ['note' => 'Registro manual; Housekeeping no procesa pagos ni integra con ATOM.'],
                'created_at' => $now,
            ]);

            $lockedCard->forceFill(['status' => 'active', 'activated_at' => $now])->save();
            $this->audit($lockedCard, $operatorId, 'sale_recorded_and_activated', [
                'gift_card_sale_uuid' => $sale->uuid,
                'amount' => (int) $lockedCard->face_value,
                'payment_method' => $sale->payment_method,
                'atom_reference' => $sale->atom_reference,
                'verification' => 'manual_operator_attestation',
            ]);

            return $sale;
        }, 3);
    }

    public function block(GiftCard $card, int $operatorId, string $reason): GiftCard
    {
        return DB::transaction(function () use ($card, $operatorId, $reason): GiftCard {
            $lockedCard = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedCard->status, ['generated', 'active'], true), 409, 'Esta Gift Card no se puede bloquear desde su estado actual.');
            abort_if($lockedCard->redemptions()->whereIn('status', ['reserved', 'review_required'])->exists(), 409, 'La Gift Card tiene una reserva pendiente que debe resolverse primero.');

            $oldStatus = $lockedCard->status;
            $lockedCard->forceFill(['status' => 'blocked'])->save();
            $this->audit($lockedCard, $operatorId, 'gift_card_blocked', ['from' => $oldStatus, 'reason' => $reason]);

            return $lockedCard;
        }, 3);
    }

    public function unblock(GiftCard $card, int $operatorId, string $reason): GiftCard
    {
        return DB::transaction(function () use ($card, $operatorId, $reason): GiftCard {
            $lockedCard = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedCard->status === 'blocked', 409, 'La Gift Card no está bloqueada.');
            $summary = $this->ledger->summary($lockedCard);
            $nextStatus = $summary['balance'] > 0 ? 'active' : ($lockedCard->activated_at ? 'spent' : 'generated');
            $lockedCard->forceFill(['status' => $nextStatus])->save();
            $this->audit($lockedCard, $operatorId, 'gift_card_unblocked', ['to' => $nextStatus, 'reason' => $reason]);

            return $lockedCard;
        }, 3);
    }

    public function reservePhysical(GiftCard $card, int $saleTotal, string $idempotencyKey, int $operatorId): GiftCardRedemption
    {
        abort_unless((bool) config('gift_cards.physical_redemption_enabled', false), 423, 'El canje presencial está cerrado hasta aprobar el procedimiento contable con ATOM.');

        return DB::transaction(function () use ($card, $saleTotal, $idempotencyKey, $operatorId): GiftCardRedemption {
            $lockedCard = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            $existing = GiftCardRedemption::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                abort_unless($existing->gift_card_id === $lockedCard->id && $existing->sale_total === $saleTotal, 409, 'La clave de solicitud ya fue utilizada con otros datos.');

                return $existing;
            }

            abort_unless($lockedCard->modality === 'physical_single_use', 422, 'Esta tarjeta no corresponde al flujo físico de un uso.');
            abort_unless($lockedCard->status === 'active', 409, 'La Gift Card no está habilitada para canje.');
            abort_unless($lockedCard->sale()->exists(), 409, 'La Gift Card no tiene una venta de activación registrada.');
            abort_unless($saleTotal >= (int) $lockedCard->face_value, 422, 'La compra debe ser igual o superior al valor nominal para no perder saldo.');

            $summary = $this->ledger->summary($lockedCard);
            abort_unless($summary['available'] === (int) $lockedCard->face_value, 409, 'El saldo está reservado o ya no coincide con el valor de la tarjeta.');
            abort_if($lockedCard->redemptions()->whereIn('status', ['reserved', 'review_required'])->exists(), 409, 'Ya existe una operación pendiente para esta Gift Card.');

            $redemption = GiftCardRedemption::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $lockedCard->id,
                'idempotency_key' => $idempotencyKey,
                'sale_total' => $saleTotal,
                'amount_reserved' => (int) $lockedCard->face_value,
                'complementary_amount' => $saleTotal - (int) $lockedCard->face_value,
                'status' => 'reserved',
                'reconciliation_status' => 'pending_atom',
                'reserved_by' => $operatorId,
                'reserved_at' => now(),
            ]);

            GiftCardMovement::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $lockedCard->id,
                'gift_card_redemption_id' => $redemption->id,
                'type' => 'reservation_created',
                'amount_delta' => 0,
                'balance_after' => $summary['balance'],
                'idempotency_key' => 'redemption:'.$redemption->uuid.':reserved',
                'reconciliation_status' => 'pending_atom',
                'operator_id' => $operatorId,
                'created_at' => now(),
            ]);
            $this->audit($lockedCard, $operatorId, 'physical_redemption_reserved', ['redemption_uuid' => $redemption->uuid, 'amount_reserved' => $redemption->amount_reserved]);

            return $redemption;
        }, 3);
    }

    public function confirmPhysical(GiftCardRedemption $redemption, array $data, int $operatorId): GiftCardRedemption
    {
        abort_unless((bool) config('gift_cards.physical_redemption_enabled', false), 423, 'El canje presencial está cerrado hasta aprobar el procedimiento contable con ATOM.');
        abort_unless($data['verified_in_atom'] ?? false, 422, 'Confirma la verificación manual de la venta en ATOM.');

        return DB::transaction(function () use ($redemption, $data, $operatorId): GiftCardRedemption {
            $initial = GiftCardRedemption::findOrFail($redemption->id);
            $card = GiftCard::query()->whereKey($initial->gift_card_id)->lockForUpdate()->firstOrFail();
            $locked = GiftCardRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'consumed') {
                abort_unless($locked->atom_reference === trim($data['atom_reference']), 409, 'La solicitud ya se confirmó con otra referencia ATOM.');

                return $locked;
            }

            abort_unless($locked->status === 'reserved', 409, 'La reserva ya no está disponible para confirmar.');
            abort_unless($card->status === 'active', 409, 'La Gift Card ya no está activa.');
            if ($locked->complementary_amount > 0) {
                abort_unless(in_array($data['complementary_payment_method'] ?? null, ['cash', 'debit', 'transfer'], true), 422, 'Selecciona el medio real usado para cobrar la diferencia.');
            }

            $summary = $this->ledger->summary($card);
            abort_unless($summary['reserved'] >= $locked->amount_reserved && $summary['balance'] >= $locked->amount_reserved, 409, 'La reserva ya no está cubierta por el saldo.');
            $balanceAfter = $summary['balance'] - $locked->amount_reserved;
            $now = now();
            $locked->forceFill([
                'complementary_payment_method' => $data['complementary_payment_method'] ?? null,
                'atom_reference' => trim($data['atom_reference']),
                'status' => 'consumed',
                'reconciliation_status' => 'review_required',
                'confirmed_by' => $operatorId,
                'confirmed_at' => $now,
            ])->save();

            GiftCardMovement::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $card->id,
                'gift_card_redemption_id' => $locked->id,
                'type' => 'redemption',
                'amount_delta' => -$locked->amount_reserved,
                'balance_after' => $balanceAfter,
                'reference' => $locked->atom_reference,
                'payment_method' => $locked->complementary_payment_method,
                'reconciliation_status' => 'review_required',
                'idempotency_key' => 'redemption:'.$locked->uuid.':consumed',
                'operator_id' => $operatorId,
                'details' => ['sale_total' => $locked->sale_total, 'complementary_amount' => $locked->complementary_amount],
                'created_at' => $now,
            ]);

            $card->forceFill(['status' => 'spent'])->save();
            $this->audit($card, $operatorId, 'physical_redemption_consumed_review', [
                'redemption_uuid' => $locked->uuid,
                'amount' => $locked->amount_reserved,
                'sale_total' => $locked->sale_total,
                'complementary_amount' => $locked->complementary_amount,
                'atom_reference' => $locked->atom_reference,
            ]);

            return $locked;
        }, 3);
    }

    public function releaseReservation(GiftCardRedemption $redemption, int $operatorId, string $reason, bool $verifiedNotSold): GiftCardRedemption
    {
        abort_unless((bool) config('gift_cards.physical_redemption_enabled', false), 423, 'El canje presencial está cerrado hasta aprobar el procedimiento contable con ATOM.');
        abort_unless($verifiedNotSold, 422, 'Confirma que existe evidencia de que la venta no se realizó.');

        return DB::transaction(function () use ($redemption, $operatorId, $reason): GiftCardRedemption {
            $initial = GiftCardRedemption::findOrFail($redemption->id);
            $card = GiftCard::query()->whereKey($initial->gift_card_id)->lockForUpdate()->firstOrFail();
            $locked = GiftCardRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'released') {
                abort_unless($locked->release_reason === $reason, 409, 'La reserva ya fue liberada con otra observación.');

                return $locked;
            }
            abort_unless(in_array($locked->status, ['reserved', 'review_required'], true), 409, 'Solo se pueden liberar reservas pendientes.');

            $summary = $this->ledger->summary($card);
            $locked->forceFill([
                'status' => 'released',
                'reconciliation_status' => 'operator_attested_not_sold',
                'released_by' => $operatorId,
                'released_at' => now(),
                'release_reason' => $reason,
            ])->save();
            GiftCardMovement::create([
                'uuid' => (string) Str::uuid(),
                'gift_card_id' => $card->id,
                'gift_card_redemption_id' => $locked->id,
                'type' => 'reservation_released',
                'amount_delta' => 0,
                'balance_after' => $summary['balance'],
                'idempotency_key' => 'redemption:'.$locked->uuid.':released',
                'reconciliation_status' => 'operator_attested_not_sold',
                'operator_id' => $operatorId,
                'details' => ['reason' => $reason],
                'created_at' => now(),
            ]);
            $this->audit($card, $operatorId, 'physical_redemption_reservation_released', ['redemption_uuid' => $locked->uuid, 'reason' => $reason]);

            return $locked;
        }, 3);
    }

    private function sameSaleRequest(GiftCardSale $sale, GiftCard $card, array $data, int $operatorId): bool
    {
        return $sale->gift_card_id === $card->id
            && $sale->payment_method === $data['payment_method']
            && $sale->atom_reference === trim($data['atom_reference'])
            && $sale->observation === ($data['observation'] ?? null)
            && $sale->operator_id === $operatorId;
    }

    private function audit(GiftCard $card, int $operatorId, string $event, array $details): void
    {
        GiftCardAdminEvent::create([
            'gift_card_batch_id' => $card->batch_id,
            'gift_card_id' => $card->id,
            'actor_id' => $operatorId,
            'event' => $event,
            'details' => $details,
            'created_at' => now(),
        ]);
    }
}
