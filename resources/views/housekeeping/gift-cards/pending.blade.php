@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Operaciones pendientes de Gift Cards | Housekeeping')
@section('content')
<div class="hk-toolbar gift-card-toolbar"><div class="hk-page-heading"><h1>Operaciones pendientes</h1><span>Reservas abiertas y operaciones cuyo estado de conciliación requiere revisión.</span></div><div class="gift-card-actions"><a class="hk-button" href="{{ route('housekeeping.gift-cards.scan') }}">Escanear / Canjear</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.movements') }}">Movimientos</a></div></div>
<p class="gift-card-operation-notice">No se liberan reservas automáticamente. La referencia ATOM y la verificación pendiente deben resolverse conforme al procedimiento contable aprobado.</p>
<div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Fecha</th><th>Gift Card</th><th>Lote</th><th>Estado</th><th>Conciliación</th><th>Importe reservado / aplicado</th><th>Referencia ATOM</th><th>Operador</th></tr></thead><tbody>
@forelse($operations as $operation)
    <tr><td>{{ $operation->created_at->format('d/m/Y H:i:s') }}</td><td><a href="{{ route('housekeeping.gift-cards.cards.show', $operation->card) }}">{{ $operation->card->uuid }}</a></td><td>{{ $operation->card->batch->batch_reference }}</td><td>{{ $operation->status }}</td><td>{{ $operation->reconciliation_status }}</td><td>${{ number_format($operation->amount_reserved, 0, ',', '.') }} CLP</td><td>{{ $operation->atom_reference ?: '—' }}</td><td>{{ $operation->confirmer?->name ?? $operation->reserver?->name ?? '—' }}</td></tr>
@empty<tr><td colspan="8">No hay operaciones pendientes de revisión.</td></tr>@endforelse
</tbody></table></div>
<x-housekeeping.pagination :paginator="$operations" />
<a class="hk-secondary" href="{{ route('housekeeping.gift-cards.index') }}">Volver a Gift Cards</a>
@endsection
