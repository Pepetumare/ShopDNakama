<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\GiftCardRedemption;
use App\Models\GiftCardTemplate;
use App\Models\User;
use App\Services\GiftCardCodeService;
use App\Services\GiftCardLedgerService;
use Illuminate\Support\Str;
use Tests\StoreTestCase;

class GiftCardOperationsTest extends StoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        config(['gift_cards.physical_redemption_enabled' => false, 'gift_cards.digital_redemption_enabled' => false]);
    }

    public function test_admin_can_record_atom_sale_and_activate_once_with_fixed_nominal_balance(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = $this->activationPayload('ATOM-VENTA-100', 'debit');
        $route = route('housekeeping.gift-cards.cards.activate', $card);

        $this->actingAs($admin)->post($route, $payload)->assertRedirect(route('housekeeping.gift-cards.cards.show', $card));
        $this->assertSame('active', $card->fresh()->status);
        $this->assertSame(10000, (int) $card->fresh()->face_value);
        $this->assertDatabaseCount('gift_card_sales', 1);
        $this->assertDatabaseCount('gift_card_movements', 1);
        $this->assertDatabaseHas('gift_card_sales', ['gift_card_id' => $card->id, 'amount' => 10000, 'payment_method' => 'debit', 'atom_reference' => 'ATOM-VENTA-100', 'operator_id' => $admin->id]);
        $this->assertDatabaseHas('gift_card_movements', ['gift_card_id' => $card->id, 'type' => 'activation', 'amount_delta' => 10000, 'balance_after' => 10000]);
        $this->assertSame(['activated' => 10000, 'balance' => 10000, 'reserved' => 0, 'available' => 10000], app(GiftCardLedgerService::class)->summary($card->fresh()));

        $this->post($route, $payload)->assertRedirect(route('housekeeping.gift-cards.cards.show', $card));
        $this->assertDatabaseCount('gift_card_sales', 1);
        $this->assertDatabaseCount('gift_card_movements', 1);
        $this->post($route, $this->activationPayload('ATOM-OTRA-VENTA', 'cash'))->assertStatus(409);
        $this->assertDatabaseCount('gift_card_sales', 1);
    }

    public function test_activation_requires_atom_reference_payment_and_explicit_verification(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $route = route('housekeeping.gift-cards.cards.activate', $card);
        $this->actingAs($admin)->post($route, ['payment_method' => 'bitcoin', 'idempotency_key' => (string) Str::uuid(), 'verified_in_atom' => '1'])->assertSessionHasErrors(['payment_method', 'atom_reference']);
        $this->post($route, array_merge($this->activationPayload('ATOM-OK', 'cash'), ['verified_in_atom' => '0']))->assertSessionHasErrors('verified_in_atom');
        $this->assertSame('generated', $card->fresh()->status);
        $this->assertDatabaseCount('gift_card_sales', 0);
        $this->assertDatabaseCount('gift_card_movements', 0);
    }

    public function test_two_cards_can_share_one_atom_reference_without_sharing_activation_or_balance(): void
    {
        [$first] = $this->makeCard();
        [$second] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.cards.activate', $first), $this->activationPayload('ATOM-BOLETA-55', 'cash'))->assertRedirect();
        $this->post(route('housekeeping.gift-cards.cards.activate', $second), $this->activationPayload('ATOM-BOLETA-55', 'cash'))->assertRedirect();
        $this->assertDatabaseCount('gift_card_sales', 2);
        $this->assertDatabaseCount('gift_card_movements', 2);
        $this->assertSame(10000, (int) $first->fresh()->movements()->sum('amount_delta'));
        $this->assertSame(10000, (int) $second->fresh()->movements()->sum('amount_delta'));
    }

    public function test_scan_accepts_existing_sdngc_qr_prefix_and_does_not_render_full_code(): void
    {
        [$card, $code] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('housekeeping.gift-cards.scan'))->assertOk()->assertDontSee($code);
        $this->post(route('housekeeping.gift-cards.scan.lookup'), ['code' => 'SDN-GC:'.$code])->assertRedirect(route('housekeeping.gift-cards.scan'));
        $response = $this->get(route('housekeeping.gift-cards.scan'));
        $response->assertOk()->assertSee($card->uuid)->assertSee('todavía no está activada')->assertDontSee($code);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'gift_card_scanned_or_looked_up']);
    }

    public function test_scan_uses_generic_message_for_invalid_or_unknown_codes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.scan.lookup'), ['code' => 'SDN-GC:SDN-AAAAAAAAAAAAAAAAAAAAAAAAAA'])->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->get(route('housekeeping.gift-cards.scan'))->assertOk()->assertSee('No fue posible consultar la Gift Card.');
        $this->assertDatabaseCount('gift_card_admin_events', 0);
    }

    public function test_gift_card_actions_remain_admin_only(): void
    {
        [$card] = $this->makeCard();
        $this->get(route('housekeeping.gift-cards.scan'))->assertRedirect(route('housekeeping.login'));
        $this->actingAs(User::factory()->create())->get(route('housekeeping.gift-cards.scan'))->assertForbidden();
        $this->post(route('housekeeping.gift-cards.cards.activate', $card), $this->activationPayload('ATOM-1', 'cash'))->assertForbidden();
        $this->post(route('housekeeping.gift-cards.scan.lookup'), ['code' => 'invalid'])->assertForbidden();
    }

    public function test_block_and_unblock_are_audited_without_changing_financial_balance(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(
            route('housekeeping.gift-cards.cards.activate', $card),
            $this->activationPayload('ATOM-12', 'cash'),
        )->assertRedirect();

        $this->post(route('housekeeping.gift-cards.cards.block', $card), [
            'reason' => 'Consulta del titular',
            'confirm' => '1',
        ])->assertRedirect();
        $this->assertSame('blocked', $card->fresh()->status);
        $this->assertSame(10000, (int) $card->fresh()->movements()->sum('amount_delta'));
        $this->post(
            route('housekeeping.gift-cards.cards.activate', $card),
            $this->activationPayload('ATOM-13', 'debit'),
        )->assertStatus(409);

        $this->post(route('housekeeping.gift-cards.cards.unblock', $card), [
            'reason' => 'Se resolvió la consulta',
            'confirm' => '1',
        ])->assertRedirect();
        $this->assertSame('active', $card->fresh()->status);
        $this->assertSame(10000, (int) $card->fresh()->movements()->sum('amount_delta'));
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'gift_card_blocked']);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'gift_card_unblocked']);
    }

    public function test_physical_and_digital_redemption_are_closed_by_default(): void
    {
        [$physical] = $this->makeCard();
        [$digital] = $this->makeCard('digital_account_balance');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.cards.activate', $physical), $this->activationPayload('ATOM-2', 'transfer'))->assertRedirect();
        $this->post(route('housekeeping.gift-cards.cards.activate', $digital), $this->activationPayload('ATOM-3', 'transfer'))->assertRedirect();

        $payload = ['sale_total' => 10000, 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('housekeeping.gift-cards.cards.redemptions.reserve', $physical), $payload)->assertStatus(423);
        $this->post(route('housekeeping.gift-cards.cards.redemptions.reserve', $digital), $payload)->assertStatus(423);
        $this->assertDatabaseCount('gift_card_redemptions', 0);
        $this->assertDatabaseCount('gift_card_movements', 2);
    }

    public function test_physical_reservation_confirmation_is_atomic_idempotent_and_remains_pending_atom_review(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.cards.activate', $card), $this->activationPayload('ATOM-10', 'cash'))->assertRedirect();
        config(['gift_cards.physical_redemption_enabled' => true]);

        $key = (string) Str::uuid();
        $reserveRoute = route('housekeeping.gift-cards.cards.redemptions.reserve', $card);
        $this->post($reserveRoute, ['sale_total' => 9999, 'idempotency_key' => (string) Str::uuid()])->assertStatus(422);
        $this->assertDatabaseCount('gift_card_redemptions', 0);
        $this->post($reserveRoute, ['sale_total' => 15000, 'idempotency_key' => $key])->assertRedirect(route('housekeeping.gift-cards.scan'));
        $redemption = GiftCardRedemption::firstOrFail();
        $this->assertSame('reserved', $redemption->status);
        $this->assertSame(10000, $redemption->amount_reserved);
        $this->assertSame(5000, $redemption->complementary_amount);
        $this->assertSame(0, app(GiftCardLedgerService::class)->summary($card->fresh())['available']);
        $this->post($reserveRoute, ['sale_total' => 15000, 'idempotency_key' => $key])->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->assertDatabaseCount('gift_card_redemptions', 1);
        $this->post($reserveRoute, ['sale_total' => 15000, 'idempotency_key' => (string) Str::uuid()])->assertStatus(409);

        $confirmRoute = route('housekeeping.gift-cards.redemptions.confirm', $redemption);
        $confirmData = ['atom_reference' => 'ATOM-MIXTA-10', 'complementary_payment_method' => 'cash', 'verified_in_atom' => '1'];
        $this->post($confirmRoute, $confirmData)->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->assertSame('spent', $card->fresh()->status);
        $this->assertSame('consumed', $redemption->fresh()->status);
        $this->assertSame('review_required', $redemption->fresh()->reconciliation_status);
        $this->assertSame(0, app(GiftCardLedgerService::class)->summary($card->fresh())['balance']);
        $this->post($confirmRoute, $confirmData)->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->assertDatabaseCount('gift_card_movements', 3);
        $this->assertDatabaseHas('gift_card_movements', ['gift_card_redemption_id' => $redemption->id, 'type' => 'redemption', 'amount_delta' => -10000, 'reconciliation_status' => 'review_required']);
        $this->actingAs($admin)->get(route('housekeeping.gift-cards.pending'))->assertOk()->assertSee('ATOM-MIXTA-10')->assertSee('review_required');
    }

    public function test_reservation_release_requires_not_sold_attestation_and_is_idempotent(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.cards.activate', $card), $this->activationPayload('ATOM-11', 'cash'))->assertRedirect();
        config(['gift_cards.physical_redemption_enabled' => true]);
        $this->post(route('housekeeping.gift-cards.cards.redemptions.reserve', $card), ['sale_total' => 10000, 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $redemption = GiftCardRedemption::firstOrFail();
        $route = route('housekeeping.gift-cards.redemptions.release', $redemption);
        $this->post($route, ['reason' => 'Venta anulada', 'verified_not_sold' => '0'])->assertSessionHasErrors('verified_not_sold');
        $this->assertSame('reserved', $redemption->fresh()->status);
        $payload = ['reason' => 'Se verificó en ATOM que no hubo venta', 'verified_not_sold' => '1'];
        $this->post($route, $payload)->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->assertSame('released', $redemption->fresh()->status);
        $this->assertSame(10000, app(GiftCardLedgerService::class)->summary($card->fresh())['available']);
        $this->post($route, $payload)->assertRedirect(route('housekeeping.gift-cards.scan'));
        $this->assertDatabaseCount('gift_card_movements', 3);
    }

    public function test_csv_export_masks_codes_and_escapes_formula_like_atom_references(): void
    {
        [$card] = $this->makeCard();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.cards.activate', $card), $this->activationPayload('=HYPERLINK("https://bad.invalid")', 'transfer'))->assertRedirect();
        $response = $this->get(route('housekeeping.gift-cards.movements.export'));
        $response->assertOk()->assertDownload();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(app(GiftCardCodeService::class)->reveal($card), $csv);
        $this->assertDatabaseHas('gift_card_admin_events', ['event' => 'gift_card_movements_exported', 'actor_id' => $admin->id]);
    }

    private function activationPayload(string $atomReference, string $method): array
    {
        return [
            'payment_method' => $method,
            'atom_reference' => $atomReference,
            'idempotency_key' => (string) Str::uuid(),
            'verified_in_atom' => '1',
        ];
    }

    private function makeCard(string $modality = 'physical_single_use'): array
    {
        $template = GiftCardTemplate::where('face_value', 10000)->where('modality', $modality)->firstOrFail();
        $issued = app(GiftCardCodeService::class)->issue();
        $batch = GiftCardBatch::create([
            'uuid' => (string) Str::uuid(), 'template_id' => $template->id, 'modality' => $template->modality,
            'quantity' => 1, 'unit_face_value' => $template->face_value, 'nominal_total' => $template->face_value,
            'request_key' => (string) Str::uuid(), 'batch_reference' => 'GC-TEST-'.strtoupper(Str::random(10)),
            'created_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);
        $card = GiftCard::forceCreate([
            'uuid' => (string) Str::uuid(), 'batch_id' => $batch->id, 'template_id' => $template->id,
            'modality' => $template->modality, 'face_value' => $template->face_value, 'currency' => 'CLP',
            'code_ciphertext' => $issued['ciphertext'], 'code_digest' => $issued['digest'],
            'code_last_four' => $issued['last_four'], 'status' => 'generated',
        ]);

        return [$card->load('template', 'batch'), $issued['display']];
    }
}
