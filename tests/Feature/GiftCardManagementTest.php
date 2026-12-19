<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTemplate;
use App\Models\User;
use App\Services\GiftCardArtwork;
use App\Services\GiftCardCodeService;
use App\Services\GiftCardPrintProfile;
use App\Services\GiftCardPrintService;
use App\Services\GiftCardZipService;
use Illuminate\Support\Str;
use Tests\StoreTestCase;

class GiftCardManagementTest extends StoreTestCase
{
    private string $printProfilePath;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        $this->printProfilePath = storage_path('framework/testing/gift-card-print-profile-'.Str::uuid().'.json');
        config(['gift_cards.print.profile_path' => $this->printProfilePath]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->printProfilePath)) {
            @unlink($this->printProfilePath);
        }
        parent::tearDown();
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
        $service = app(GiftCardPrintService::class);
        $pdf = $service->pdf([$card]);
        $fronts = $service->frontsPdf([$card]);
        $backs = $service->backsPdf([$card]);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertStringContainsString('/Count 1', $fronts);
        $this->assertStringContainsString('/Count 1', $backs);
        $this->assertPdfPageSize($fronts, 100, 150);
        $this->assertPdfPageSize($backs, 100, 150);
        $this->assertGreaterThan(strlen(file_get_contents(public_path('giftcards/008_Giftcard_10000.png'))), strlen($pdf));
    }

    public function test_print_geometry_matches_both_paper_profiles_and_flip_transformations(): void
    {
        [$cardA] = $this->makeCard();
        [$cardB] = $this->makeCard();
        $service = app(GiftCardPrintService::class);
        $standard = $service->geometry(['paper_profile' => '10x15']);
        $this->assertSame(100.0, $standard['paper_width_mm']);
        $this->assertSame(150.0, $standard['paper_height_mm']);
        $this->assertSame(85.6, $standard['card_width_mm']);
        $this->assertSame(54.0, $standard['card_height_mm']);
        $this->assertSame(4.0, $standard['card_gap_mm']);
        $this->assertSame([['x_mm' => 7.2, 'y_mm' => 16.0], ['x_mm' => 7.2, 'y_mm' => 74.0]], $standard['front_slots']);
        $this->assertSame($standard['front_slots'], $standard['back_slots']);

        $fourBySix = $service->geometry(['paper_profile' => '4x6']);
        $this->assertSame(101.6, $fourBySix['paper_width_mm']);
        $this->assertSame(152.4, $fourBySix['paper_height_mm']);
        $this->assertSame([['x_mm' => 8.0, 'y_mm' => 18.4], ['x_mm' => 8.0, 'y_mm' => 76.4]], $fourBySix['front_slots']);

        $flipped = $service->geometry(['flip_mode' => 'top_bottom']);
        $this->assertSame([['x_mm' => 7.2, 'y_mm' => 80.0], ['x_mm' => 7.2, 'y_mm' => 22.0]], $flipped['back_slots']);
        $adjusted = $service->geometry(['flip_mode' => 'top_bottom', 'offset_x_mm' => 0.25, 'offset_y_mm' => -0.5]);
        $this->assertSame([['x_mm' => 7.45, 'y_mm' => 79.5], ['x_mm' => 7.45, 'y_mm' => 21.5]], $adjusted['back_slots']);

        $frontPlacements = $service->placements([$cardA, $cardB], 'front');
        $backPlacements = $service->placements([$cardA, $cardB], 'back', ['flip_mode' => 'top_bottom', 'rotate_180' => true]);
        $this->assertSame([$cardA->uuid, $cardB->uuid], array_column($frontPlacements, 'card_uuid'));
        $this->assertSame([$cardA->uuid, $cardB->uuid], array_column($backPlacements, 'card_uuid'));
        $this->assertSame([0, 1], array_column($backPlacements, 'slot'));
        $this->assertSame([true, true], array_column($backPlacements, 'rotate_180'));
    }

    public function test_print_sheet_counts_and_odd_lot_keep_blank_slots_without_duplicating_cards(): void
    {
        [$card] = $this->makeCard();
        $service = app(GiftCardPrintService::class);
        foreach ([1 => 1, 2 => 1, 3 => 2, 10 => 5, 20 => 10, 50 => 25] as $quantity => $pages) {
            $this->assertSame($pages, $service->pageCountFor($quantity));
        }

        $threeCardPages = array_chunk([$card, $card, $card], 2);
        $this->assertCount(2, $threeCardPages);
        $this->assertCount(2, $threeCardPages[0]);
        $this->assertCount(1, $threeCardPages[1]);
        $oddFronts = $service->frontsPdf([$card, $card, $card]);
        $oddBacks = $service->backsPdf([$card, $card, $card]);
        $this->assertSame(2, $this->pdfPageCount($oddFronts));
        $this->assertSame(2, $this->pdfPageCount($oddBacks));

        $twentyFronts = $service->frontsPdf(array_fill(0, 20, $card));
        $twentyBacks = $service->backsPdf(array_fill(0, 20, $card));
        $this->assertSame(10, $this->pdfPageCount($twentyFronts));
        $this->assertSame(10, $this->pdfPageCount($twentyBacks));
        $this->assertSame(20, $this->pdfPageCount($service->pdf(array_fill(0, 20, $card))));
    }

    public function test_print_profile_is_admin_only_validated_and_persisted_outside_public_storage(): void
    {
        [$card] = $this->makeCard();
        $batch = $card->batch;
        $route = route('housekeeping.gift-cards.batches.print-profile', $batch);
        $this->post($route, [])->assertRedirect(route('housekeeping.login'));
        $this->actingAs(User::factory()->create())->post($route, [])->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'paper_profile' => '4x6',
            'flip_mode' => 'top_bottom',
            'rotate_180' => '1',
            'offset_x_mm' => '0.25',
            'offset_y_mm' => '-0.5',
            'reverse_page_order' => '1',
            'cut_guides' => '0',
        ];
        $this->actingAs($admin)->post($route, $payload)->assertRedirect(route('housekeeping.gift-cards.batches.show', $batch));
        $settings = app(GiftCardPrintProfile::class)->current();
        $this->assertSame('4x6', $settings['paper_profile']);
        $this->assertSame('top_bottom', $settings['flip_mode']);
        $this->assertTrue($settings['rotate_180']);
        $this->assertSame(0.25, $settings['offset_x_mm']);
        $this->assertSame(-0.5, $settings['offset_y_mm']);
        $this->assertTrue($settings['reverse_page_order']);
        $this->assertFalse($settings['cut_guides']);
        $this->assertFileExists($this->printProfilePath);
        $this->assertStringNotContainsString('public', $this->printProfilePath);

        $this->post($route, array_merge($payload, ['offset_x_mm' => '0.3']))->assertSessionHasErrors('offset_x_mm');
        $frontCalibration = $this->get(route('housekeeping.gift-cards.batches.calibration.front', $batch));
        $frontCalibration->assertOk()->assertDownload($batch->batch_reference.'-Calibracion-Frente-4x6.pdf');
        $this->assertPdfPageSize($frontCalibration->streamedContent(), 101.6, 152.4);
        $backCalibration = $this->get(route('housekeeping.gift-cards.batches.calibration.back', $batch));
        $backCalibration->assertOk()->assertDownload($batch->batch_reference.'-Calibracion-Reverso-4x6.pdf');
        $this->assertStringNotContainsString($card->code_last_four, $backCalibration->streamedContent());
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_batch_id' => $batch->id, 'event' => 'print_profile_updated', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_batch_id' => $batch->id, 'event' => 'print_calibration_back_requested']);
    }

    public function test_batch_separate_pdfs_are_admin_only_audited_and_reprints_do_not_change_codes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = GiftCardTemplate::where('face_value', 10000)->where('modality', 'physical_single_use')->firstOrFail();
        $this->actingAs($admin)->post(route('housekeeping.gift-cards.batches.store'), [
            'template_id' => $template->id, 'quantity' => 3, 'request_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $batch = GiftCardBatch::firstOrFail();
        $cards = $batch->cards()->orderBy('id')->get();
        $digestsBefore = $cards->pluck('code_digest')->all();
        $this->actingAs(User::factory()->create())->get(route('housekeeping.gift-cards.batches.pdf.fronts', $batch))->assertForbidden();

        $frontResponse = $this->actingAs($admin)->get(route('housekeeping.gift-cards.batches.pdf.fronts', $batch));
        $frontResponse->assertOk()->assertDownload($batch->batch_reference.'-Frentes-10x15.pdf');
        $fronts = $frontResponse->streamedContent();
        $this->assertSame(2, $this->pdfPageCount($fronts));
        $this->assertPdfPageSize($fronts, 100, 150);
        $backResponse = $this->get(route('housekeeping.gift-cards.batches.pdf.backs', $batch));
        $backResponse->assertOk()->assertDownload($batch->batch_reference.'-Reversos-10x15.pdf');
        $backs = $backResponse->streamedContent();
        $this->assertSame(2, $this->pdfPageCount($backs));
        $this->assertPdfPageSize($backs, 100, 150);
        $this->assertSame($digestsBefore, $batch->cards()->orderBy('id')->pluck('code_digest')->all());
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_batch_id' => $batch->id, 'event' => 'batch_fronts_pdf_download_requested']);
        $this->assertDatabaseHas('gift_card_admin_events', ['gift_card_batch_id' => $batch->id, 'event' => 'batch_backs_pdf_download_requested']);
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

    private function pdfPageCount(string $pdf): int
    {
        preg_match_all('~/Type\s*/Page\b~', $pdf, $matches);

        return count($matches[0]);
    }

    private function assertPdfPageSize(string $pdf, float $widthMm, float $heightMm): void
    {
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([0-9.]+)\s+([0-9.]+)\s*\]/', $pdf);
        preg_match('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([0-9.]+)\s+([0-9.]+)\s*\]/', $pdf, $matches);
        $this->assertEqualsWithDelta($widthMm, (float) $matches[1] * 25.4 / 72, 0.02);
        $this->assertEqualsWithDelta($heightMm, (float) $matches[2] * 25.4 / 72, 0.02);
    }
}
