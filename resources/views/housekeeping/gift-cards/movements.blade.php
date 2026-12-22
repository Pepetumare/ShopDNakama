@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Movimientos de Gift Cards | Housekeeping')
@section('content')
<div class="hk-toolbar gift-card-toolbar"><div class="hk-page-heading"><h1>Movimientos de Gift Cards</h1><span>Libro financiero inmutable de activaciones, reservas, consumos y liberaciones.</span></div><div class="gift-card-actions"><a class="hk-button" href="{{ route('housekeeping.gift-cards.movements.export') }}">Exportar CSV para Excel</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.pending') }}">Operaciones pendientes</a></div></div>
<p class="hk-help">El CSV no contiene códigos completos ni datos de clientes. Las celdas que podrían interpretarse como fórmulas se exportan como texto.</p>
<section class="gift-card-section" aria-label="Libro de movimientos">
    <div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Gift Card / lote</th><th>Denominación</th><th>Modalidad</th><th>Importe</th><th>Saldo posterior</th><th>Referencia ATOM</th><th>Medio</th><th>Operador</th><th>Conciliación</th></tr></thead><tbody>
    @forelse($movements as $movement)
        @php($reference = $movement->reference ?: $movement->redemption?->atom_reference ?: $movement->sale?->atom_reference)
        @php($paymentMethod = $movement->payment_method ?: $movement->redemption?->complementary_payment_method ?: $movement->sale?->payment_method)
        <tr><td>{{ $movement->created_at->format('d/m/Y H:i:s') }}</td><td>{{ str_replace('_', ' ', $movement->type) }}</td><td><a href="{{ route('housekeeping.gift-cards.cards.show', $movement->card) }}">{{ $movement->card?->uuid }}</a><br><small>{{ $movement->card?->batch?->batch_reference }}</small></td><td>${{ number_format($movement->card?->face_value ?? 0, 0, ',', '.') }}</td><td>{{ $movement->card?->modality === 'physical_single_use' ? 'Física' : 'Digital' }}</td><td>${{ number_format($movement->amount_delta, 0, ',', '.') }}</td><td>${{ number_format($movement->balance_after, 0, ',', '.') }}</td><td>{{ $reference ?: '—' }}</td><td>{{ ['cash' => 'Efectivo', 'debit' => 'Débito', 'transfer' => 'Transferencia'][$paymentMethod] ?? $paymentMethod ?? '—' }}</td><td>{{ $movement->operator?->name ?? '—' }}</td><td>{{ $movement->reconciliation_status }}</td></tr>
    @empty<tr><td colspan="11">Aún no hay movimientos. La generación de un lote no activa saldo.</td></tr>@endforelse
    </tbody></table></div>
    <x-housekeeping.pagination :paginator="$movements" />
</section>
<a class="hk-secondary" href="{{ route('housekeeping.gift-cards.index') }}">Volver a Gift Cards</a>
@endsection
