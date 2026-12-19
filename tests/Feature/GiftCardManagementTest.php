<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTemplate;
use App\Models\User;
use App\Services\GiftCardArtwork;
use App\Services\GiftCardCodeService;
use App\Services\GiftCardPrintService;
use App\Services\GiftCardZipService;
use Illuminate\Support\Str;
use Tests\StoreTestCase;

class GiftCardManagementTest extends StoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
    }

    public function test_gift_card_module_is_only_available_to_administrators(): void
    {
        $this->get(route('housekeeping.gift-cards.index'))->assertRedirect(route('housekeeping.login'));
        $this->actingAs(User::factory()->create())->get(route('housekeeping.gift-cards.index'))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('housekeeping.gift-cards.index'))->assertOk()->assertSee('Gift Cards')->assertSee('Crear lote');
        $this->get(route('housekeeping.dashboard'))->assertOk()->assertSee(route('housekeeping.gift-cards.index'));
    }

    public function test_migration_seeds_only_the_five_official_value_designs(): void
    {
        $this->assertDatabaseCount('gift_card_templates', 10);
        $this->assertDatabaseHas('gift_card_templates', ['face_value' => 10000, 'modality' => 'physical_single_use', 'front_image_path' => 'giftcards/008_Giftcard_10000.png']);
        $this->assertDatabaseHas('gift_card_templates', ['face_value' => 5000, 'front_image_path' => 'giftcards/Tarjeta regalo Shop D. Nakama de $5.000.png']);
        $this->assertDatabaseMissing('gift_card_templates', ['front_image_path' => 'giftcards/006_Polera_personalizada.png']);
        foreach (GiftCardTemplate::all() as $template) {
            $this->assertFileExists(public_path($template->front_image_path));
        }
    }

    public function test_batch_generation_is_idempotent_and_stores_unique_encrypted_codes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = GiftCardTemplate::where('face_value', 10000)->where('modality', 'physical_single_use')->firstOrFail();
        $requestKey = (string) Str::uuid();
        $payload = ['template_id' => $template->id, 'quantity' => 50, 'request_key' => $requestKey, 'description' => 'Lote de prueba'];

        $this->actingAs($admin)->post(route('housekeeping.gift-cards.batches.store'), $payload)->assertRedirect();
        $batch = GiftCardBatch::where('request_key', $requestKey)->firstOrFail();
        $this->assertSame(500000, $batch->nominal_total);
        $this->assertSame('physical_single_use', $batch->modality);
        $this->assertSame(50, $batch->cards()->count());
        $cards = $batch->cards()->get();
        $codes = $cards->map(fn (GiftCard $card) => app(GiftCardCodeService::class)->reveal($card));
        $this->assertCount(50, $codes->unique());
        foreach ($cards as $card) {
            $this->assertSame('generated', $card->status);
            $this->assertNull($card->activated_at);
            $this->assertNotSame($codes->first(), $card->code_ciphertext);
            $this->assertMatchesRegularExpression('/\ASDN(?:-[A-HJ-NP-Z2-9]{5}){5}-[A-HJ-NP-Z2-9]\z/', app(GiftCardCodeService::class)->reveal($card));
        }
        $this->assertDatabaseCount('gift_card_admin_events', 1);
        $event = GiftCardAdminEvent::firstOrFail();
        $this->assertSame('batch_generated', $event->event);
        $this->assertStringNotContainsString($codes->first(), json_encode($event->details));

        $this->post(route('housekeeping.gift-cards.batches.store'), $payload)
            ->assertRedirect(route('housekeeping.gift-cards.batches.show', $batch))
            ->assertSessionHas('status');
        $this->assertDatabaseCount('gift_card_batches', 1);
        $this->assertDatabaseCount('gift_cards', 50);
    }

    public function test_same_idempotency_key_cannot_be_reused_with_different_generation_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $templates = GiftCardTemplate::where('modality', 'physical_single_use')->orderBy('face_value')->get();
        $key = (string) Str::uuid();
        $payload = ['template_id' => $templates[0]->id, 'quantity' => 1, 'request_key' => $key];
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.batches.store'), $payload)->assertRedirect();
        $payload['template_id'] = $templates[1]->id;
        $this->post(route('housekeeping.gift-cards.batches.store'), $payload)->assertStatus(409);
        $this->assertDatabaseCount('gift_card_batches', 1);
    }

    public function test_generated_cards_cannot_be_activated_or_redeemed_in_phase_a(): void
    {
        $this->assertFalse(app('router')->has('housekeeping.gift-cards.activate'));
        $this->assertFalse(app('router')->has('housekeeping.gift-cards.redeem'));
        $this->assertFalse(app('router')->has('gift-cards.redeem'));
        $this->assertDatabaseMissing('gift_cards', ['status' => 'active']);
    }

    public function test_index_masks_codes_but_authorized_card_detail_reveals_and_audits_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = GiftCardTemplate::where('face_value', 3500)->where('modality', 'digital_account_balance')->firstOrFail();
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.batches.store'), [
            'template_id' => $template->id, 'quantity' => 1, 'request_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $card = GiftCard::firstOrFail();
        $code = app(GiftCardCodeService::class)->reveal($card);
        $this->get(route('housekeeping.gift-cards.index'))->assertOk()->assertDontSee($code)->assertSee('•••• '.$card->code_last_four);
        $search = $this->post(route('housekeeping.gift-cards.search'), ['q' => $code]);
        $search->assertRedirect(route('housekeeping.gift-cards.index'));
        $search->assertSessionHas('gift_cards.search', ['type' => 'code_digest', 'value' => hash_hmac('sha256', app(GiftCardCodeService::class)->normalize($code), config('app.key'))]);
        $this->get(route('housekeeping.gift-cards.index'))->assertOk()->assertDontSee($code)->assertSee('•••• '.$card->code_last_four);
        $this->post(route('housekeeping.gift-cards.search'), ['q' => str_repeat('X', 65)])->assertRedirect(route('housekeeping.gift-cards.index'));
        $this->assertFalse(session()->has('_old_input.q'));
        $this->get(route('housekeeping.gift-cards.cards.show', $card))->assertOk()->assertSee($code);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'code_accessed', 'actor_id' => $admin->id]);
    }

    public function test_front_is_original_art_and_reverso_contains_an_individual_qr(): void
    {
        [$card, $code] = $this->makeCard();
        $artwork = app(GiftCardArtwork::class);
        $front = $artwork->frontBytes($card);
        $this->assertSame(file_get_contents(public_path('giftcards/008_Giftcard_10000.png')), $front);
        $back = $artwork->backPng($card, $code);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $back);
        $this->assertSame([1200, 757], array_slice(getimagesizefromstring($back), 0, 2));
        $this->assertNotSame($back, app(GiftCardArtwork::class)->backPng($card, 'SDN-'.str_repeat('A-', 5).'AAAAAA'));
    }

    public function test_print_pdf_is_duplex_and_uses_original_front_art(): void
    {
        [$card] = $this->makeCard();
        $pdf = app(GiftCardPrintService::class)->pdf([$card]);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertGreaterThan(strlen(file_get_contents(public_path('giftcards/008_Giftcard_10000.png'))), strlen($pdf));
    }

    public function test_print_and_image_downloads_are_admin_only_and_audited(): void
    {
        [$card] = $this->makeCard();
        $this->get(route('housekeeping.gift-cards.cards.front', $card))->assertRedirect(route('housekeeping.login'));
        $admin = User::factory()->create(['role' => 'admin']);
        $frontResponse = $this->actingAs($admin)->get(route('housekeeping.gift-cards.cards.front', $card));
        $frontResponse->assertOk()->assertDownload('gift-card-'.$card->uuid.'-frente.png');
        $this->assertStringContainsString('private', $frontResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $frontResponse->headers->get('Cache-Control'));
        $this->get(route('housekeeping.gift-cards.cards.back', $card))->assertOk()->assertDownload('gift-card-'.$card->uuid.'-reverso.png');
        $this->get(route('housekeeping.gift-cards.cards.pdf', $card))->assertOk()->assertDownload('gift-card-'.$card->uuid.'.pdf');
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'front_download_requested']);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'back_download_requested']);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_id' => $card->id, 'event' => 'pdf_download_requested']);
    }

    public function test_batch_zip_is_private_and_contains_front_and_back_images(): void
    {
        [$card] = $this->makeCard();
        $zip = new \ZipArchive;
        $path = app(GiftCardZipService::class)->create($card->batch);
        $this->assertSame(realpath(storage_path('app/private/gift-cards')), realpath(dirname($path)));
        $this->assertTrue($zip->open($path) === true);
        $this->assertSame(2, $zip->numFiles);
        $this->assertStringEndsWith('-frente.png', $zip->getNameIndex(0));
        $this->assertStringEndsWith('-reverso.png', $zip->getNameIndex(1));
        $zip->close();
        @unlink($path);

        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('housekeeping.gift-cards.batches.zip', $card->batch));
        $response->assertOk()->assertDownload($card->batch->batch_reference.'.zip');
    }

    public function test_batch_quantity_and_template_are_server_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = GiftCardTemplate::firstOrFail();
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.batches.store'), [
            'template_id' => $template->id, 'quantity' => 51, 'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('quantity');
        $this->post(route('housekeeping.gift-cards.batches.store'), [
            'template_id' => 999999, 'quantity' => 1, 'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('template_id');
        $this->assertDatabaseCount('gift_card_batches', 0);
    }

    private function makeCard(): array
    {
        $template = GiftCardTemplate::where('face_value', 10000)->where('modality', 'physical_single_use')->firstOrFail();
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
