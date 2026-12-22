<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Models\GiftCardAdminEvent;
use App\Models\GiftCardMovement;
use App\Models\GiftCardRedemption;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GiftCardMovementController extends Controller
{
    public function index()
    {
        return view('housekeeping.gift-cards.movements', [
            'movements' => GiftCardMovement::with(['card.batch', 'operator', 'sale', 'redemption'])->latest('id')->paginate(50),
        ]);
    }

    public function pending()
    {
        return view('housekeeping.gift-cards.pending', [
            'operations' => GiftCardRedemption::with(['card.batch', 'reserver', 'confirmer', 'releaser'])
                ->where(function ($query) {
                    $query->whereIn('status', ['reserved', 'review_required'])
                        ->orWhere('reconciliation_status', 'review_required');
                })
                ->latest('id')->paginate(50),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        GiftCardAdminEvent::create([
            'actor_id' => $request->user()->id,
            'event' => 'gift_card_movements_exported',
            'details' => ['format' => 'csv'],
            'created_at' => now(),
        ]);

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Fecha', 'Tipo', 'Gift Card', 'Lote', 'Denominación CLP', 'Modalidad', 'Importe CLP', 'Saldo posterior CLP', 'Referencia ATOM', 'Medio de pago', 'Operador', 'Estado de conciliación'], ';', '"', '\\');

            GiftCardMovement::with(['card.batch', 'operator', 'sale', 'redemption'])
                ->orderBy('id')
                ->chunkById(500, function ($movements) use ($output): void {
                    foreach ($movements as $movement) {
                        $reference = $movement->reference ?: $movement->redemption?->atom_reference ?: $movement->sale?->atom_reference;
                        $method = $movement->payment_method ?: $movement->redemption?->complementary_payment_method ?: $movement->sale?->payment_method;
                        $row = [
                            optional($movement->created_at)->format('Y-m-d H:i:s'),
                            $movement->type,
                            $movement->card?->uuid,
                            $movement->card?->batch?->batch_reference,
                            $movement->card?->face_value,
                            $movement->card?->modality,
                            $movement->amount_delta,
                            $movement->balance_after,
                            $reference,
                            $method,
                            $movement->operator?->name,
                            $movement->reconciliation_status,
                        ];
                        fputcsv($output, array_map(fn ($value) => $this->spreadsheetSafe($value), $row), ';', '"', '\\');
                    }
                });
            fclose($output);
        }, 'gift-card-movements-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function spreadsheetSafe(mixed $value): string
    {
        $value = (string) ($value ?? '');
        if (preg_match('/\A[\s=+\-@]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
