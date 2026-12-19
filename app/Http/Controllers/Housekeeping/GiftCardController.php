<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTemplate;
use App\Services\GiftCardArtwork;
use App\Services\GiftCardCodeService;
use App\Services\GiftCardPrintService;
use App\Services\GiftCardZipService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GiftCardController extends Controller
{
    public function index(Request $request, GiftCardCodeService $codes)
    {
        $query = GiftCard::query()->with(['batch', 'template'])->latest('id');
        $search = $request->session()->get('gift_cards.search');
        if (is_array($search)) {
            if (($search['type'] ?? null) === 'batch') {
                $query->whereHas('batch', fn ($batch) => $batch->where('batch_reference', $search['value']));
            } elseif (($search['type'] ?? null) === 'code_digest') {
                $query->where('code_digest', $search['value']);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('modality') && in_array($request->query('modality'), ['physical_single_use', 'digital_account_balance'], true)) {
            $query->where('modality', $request->query('modality'));
        }
        if ($request->filled('status') && in_array($request->query('status'), ['generated', 'active', 'spent', 'blocked', 'void', 'review_required'], true)) {
            $query->where('status', $request->query('status'));
        }

        return view('housekeeping.gift-cards.index', [
            'cards' => $query->paginate(20)->withQueryString(),
            'batches' => GiftCardBatch::with('template')->withCount('cards')->latest('id')->paginate(10, ['*'], 'batches_page'),
            'stats' => [
                'generated' => GiftCard::where('status', 'generated')->count(),
                'pending_activation' => GiftCard::where('status', 'generated')->count(),
                'active' => GiftCard::where('status', 'active')->count(),
                'spent' => GiftCard::where('status', 'spent')->count(),
                'blocked' => GiftCard::where('status', 'blocked')->count(),
                'nominal_emitted' => GiftCardBatch::sum('nominal_total'),
                'activated_nominal' => GiftCard::whereNotNull('activated_at')->sum('face_value'),
                'redemptions_today' => 0,
                'pending_review' => GiftCard::where('status', 'review_required')->count(),
            ],
            'hasSearch' => is_array($search),
        ]);
    }

    public function search(Request $request, GiftCardCodeService $codes)
    {
        $validator = Validator::make($request->only('q', 'modality', 'status'), [
            'q' => ['required', 'string', 'max:64'],
            'modality' => ['nullable', Rule::in(['physical_single_use', 'digital_account_balance'])],
            'status' => ['nullable', Rule::in(['generated', 'active', 'spent', 'blocked', 'void', 'review_required'])],
        ]);
        if ($validator->fails()) {
            return to_route('housekeeping.gift-cards.index')->with('gift-card-search-error', 'Ingresa un código o referencia válido.');
        }
        $data = $validator->validated();
        $input = trim($data['q']);
        if (preg_match('/\AGC-[0-9]{8}-[A-F0-9]{12}\z/i', $input)) {
            $request->session()->put('gift_cards.search', ['type' => 'batch', 'value' => strtoupper($input)]);
        } elseif ($normalized = $codes->normalize($input)) {
            $request->session()->put('gift_cards.search', ['type' => 'code_digest', 'value' => $codes->digest($normalized)]);
        } else {
            $request->session()->put('gift_cards.search', ['type' => 'not_found']);
        }

        return to_route('housekeeping.gift-cards.index', array_filter([
            'modality' => $data['modality'] ?? null,
            'status' => $data['status'] ?? null,
        ]));
    }

    public function clearSearch(Request $request)
    {
        $request->session()->forget('gift_cards.search');

        return to_route('housekeeping.gift-cards.index');
    }

    public function create()
    {
        return view('housekeeping.gift-cards.create', [
            'templates' => GiftCardTemplate::where('is_active', true)->orderBy('face_value')->orderBy('modality')->get(),
            'requestKey' => (string) Str::uuid(),
            'limit' => (int) config('gift_cards.batch_limit', 50),
        ]);
    }

    public function store(Request $request, GiftCardCodeService $codes)
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer', Rule::exists('gift_card_templates', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.(int) config('gift_cards.batch_limit', 50)],
            'request_key' => ['required', 'uuid'],
            'description' => ['nullable', 'string', 'max:160'],
        ]);
        $template = GiftCardTemplate::whereKey($data['template_id'])->where('is_active', true)->firstOrFail();
        $existing = GiftCardBatch::where('request_key', $data['request_key'])->first();
        if ($existing) {
            return $this->resolveIdempotentBatch($existing, $data, (int) $request->user()->id);
        }

        try {
            $batch = DB::transaction(function () use ($data, $template, $request, $codes) {
                $batch = GiftCardBatch::create([
                    'uuid' => (string) Str::uuid(),
                    'template_id' => $template->id,
                    'modality' => $template->modality,
                    'quantity' => (int) $data['quantity'],
                    'unit_face_value' => $template->face_value,
                    'nominal_total' => $template->face_value * (int) $data['quantity'],
                    'request_key' => $data['request_key'],
                    'batch_reference' => 'GC-'.now()->format('Ymd').'-'.strtoupper(substr(str_replace('-', '', (string) Str::uuid()), 0, 12)),
                    'description' => $data['description'] ?? null,
                    'created_by' => $request->user()->id,
                ]);

                for ($index = 0; $index < (int) $data['quantity']; $index++) {
                    $issued = $codes->issue();
                    GiftCard::forceCreate([
                        'uuid' => (string) Str::uuid(),
                        'batch_id' => $batch->id,
                        'template_id' => $template->id,
                        'modality' => $template->modality,
                        'face_value' => $template->face_value,
                        'currency' => 'CLP',
                        'code_ciphertext' => $issued['ciphertext'],
                        'code_digest' => $issued['digest'],
                        'code_last_four' => $issued['last_four'],
                        'status' => 'generated',
                    ]);
                }

                $this->audit($request, $batch, null, 'batch_generated', [
                    'quantity' => $batch->quantity,
                    'unit_face_value' => $batch->unit_face_value,
                    'nominal_total' => $batch->nominal_total,
                    'modality' => $batch->modality,
                ]);

                return $batch;
            }, 3);
        } catch (QueryException $exception) {
            $existing = GiftCardBatch::where('request_key', $data['request_key'])->first();
            if ($existing) {
                return $this->resolveIdempotentBatch($existing, $data, (int) $request->user()->id);
            }
            throw $exception;
        }

        return to_route('housekeeping.gift-cards.batches.show', $batch)->with('status', 'Lote generado. Las tarjetas permanecen pendientes de activación.');
    }

    public function showBatch(GiftCardBatch $batch)
    {
        $batch->load(['template', 'creator', 'adminEvents.actor'])->loadCount('cards');

        return view('housekeeping.gift-cards.batch', [
            'batch' => $batch,
            'cards' => $batch->cards()->with('template')->orderBy('id')->paginate(50),
        ]);
    }

    public function showCard(Request $request, GiftCard $card, GiftCardCodeService $codes)
    {
        $card->load(['batch', 'template', 'adminEvents.actor']);
        $code = $codes->reveal($card);
        $this->audit($request, $card->batch, $card, 'code_accessed');

        return view('housekeeping.gift-cards.show', compact('card', 'code'));
    }

    public function front(Request $request, GiftCard $card, GiftCardArtwork $artwork): StreamedResponse
    {
        $card->load('template');
        $this->audit($request, $card->batch, $card, 'front_download_requested');
        $filename = 'gift-card-'.$card->uuid.'-frente.png';

        return response()->streamDownload(fn () => print $artwork->frontBytes($card), $filename, ['Content-Type' => 'image/png']);
    }

    public function back(Request $request, GiftCard $card, GiftCardArtwork $artwork, GiftCardCodeService $codes): StreamedResponse
    {
        $card->load('template');
        $bytes = $artwork->backPng($card, $codes->reveal($card));
        $this->audit($request, $card->batch, $card, 'back_download_requested');

        return response()->streamDownload(fn () => print $bytes, 'gift-card-'.$card->uuid.'-reverso.png', ['Content-Type' => 'image/png']);
    }

    public function cardPdf(Request $request, GiftCard $card, GiftCardPrintService $print): StreamedResponse
    {
        $card->load('template');
        $pdf = $print->pdf([$card]);
        $this->audit($request, $card->batch, $card, 'pdf_download_requested');

        return response()->streamDownload(fn () => print $pdf, 'gift-card-'.$card->uuid.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function batchPdf(Request $request, GiftCardBatch $batch, GiftCardPrintService $print): StreamedResponse
    {
        $cards = $batch->cards()->with('template')->orderBy('id')->limit(51)->get();
        abort_if($cards->count() > (int) config('gift_cards.batch_limit', 50), 413, 'El lote supera el límite de impresión configurado.');
        $pdf = $print->pdf($cards);
        $this->audit($request, $batch, null, 'batch_pdf_download_requested', ['quantity' => $cards->count()]);

        return response()->streamDownload(fn () => print $pdf, $batch->batch_reference.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function batchZip(Request $request, GiftCardBatch $batch, GiftCardZipService $zipService)
    {
        $path = $zipService->create($batch);
        $this->audit($request, $batch, null, 'batch_zip_download_requested', ['quantity' => $batch->quantity]);

        return response()->download($path, $batch->batch_reference.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    private function resolveIdempotentBatch(GiftCardBatch $batch, array $data, int $actorId)
    {
        $matches = $batch->created_by === $actorId
            && $batch->template_id === (int) $data['template_id']
            && $batch->quantity === (int) $data['quantity']
            && $batch->description === ($data['description'] ?? null);

        abort_unless($matches, 409, 'La clave de solicitud ya fue usada con otros datos.');

        return to_route('housekeeping.gift-cards.batches.show', $batch)->with('status', 'La solicitud ya había generado este lote; no se duplicaron tarjetas.');
    }

    private function audit(Request $request, ?GiftCardBatch $batch, ?GiftCard $card, string $event, array $details = []): void
    {
        GiftCardAdminEvent::create([
            'gift_card_batch_id' => $batch?->id,
            'gift_card_id' => $card?->id,
            'actor_id' => $request->user()?->id,
            'event' => $event,
            'details' => $details === [] ? null : $details,
            'created_at' => now(),
        ]);
    }
}
