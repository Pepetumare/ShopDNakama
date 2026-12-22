@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Escanear Gift Card | Housekeeping')
@section('content')
<div class="hk-toolbar gift-card-toolbar"><div class="hk-page-heading"><h1>Escanear / Canjear Gift Card</h1><span>La consulta no consume saldo. El QR se procesa en este navegador y el código se valida en el servidor.</span></div><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.index') }}">Volver a Gift Cards</a></div>
@if(session('status'))<p class="hk-success" role="status">{{ session('status') }}</p>@endif
@if(session('gift-card-scan-error'))<p class="hk-errors" role="alert">{{ session('gift-card-scan-error') }}</p>@endif
<section class="hk-panel gift-card-scan-panel" data-gift-card-scanner aria-labelledby="gift-card-scan-heading">
    <h2 id="gift-card-scan-heading">Consultar una tarjeta</h2>
    <p>Usa el lector de QR o escribe el código completo. La cámara solo solicita permiso después de pulsar “Iniciar escaneo”.</p>
    <div class="gift-card-scanner-controls"><button class="hk-button" type="button" data-scan-start>Iniciar escaneo</button><button class="hk-secondary" type="button" data-scan-stop hidden>Detener cámara</button></div>
    <video class="gift-card-scanner-video" data-scan-video muted playsinline hidden aria-label="Vista de cámara para leer el código QR de una Gift Card"></video>
    <p data-scan-status role="status" aria-live="polite">La cámara permanece apagada hasta que la actives.</p>
    <form class="gift-card-manual-lookup" method="post" action="{{ route('housekeeping.gift-cards.scan.lookup') }}" data-scan-form>
        @csrf
        <div class="hk-field"><label for="gift-card-scan-code">Código QR o código impreso</label><input id="gift-card-scan-code" name="code" type="text" maxlength="64" autocomplete="off" autocapitalize="characters" required data-scan-code></div>
        @error('code')<p class="hk-errors" role="alert">{{ $message }}</p>@enderror
        <button class="hk-button" type="submit">Consultar Gift Card</button>
    </form>
</section>

@if($card)
    @php($statusLabels = ['generated' => 'Pendiente de activación', 'active' => 'Activa', 'spent' => 'Agotada', 'blocked' => 'Bloqueada', 'void' => 'Anulada', 'review_required' => 'Revisión financiera'])
    <section class="gift-card-section" aria-labelledby="gift-card-result-heading">
        <div class="gift-card-section-heading"><h2 id="gift-card-result-heading">Resultado de la consulta</h2><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.cards.show', $card) }}">Abrir detalle administrativo</a></div>
        @if($card->status === 'generated')<p class="gift-card-operation-notice" role="status">Esta Gift Card todavía no está activada.</p>@elseif($card->status === 'spent')<p class="gift-card-operation-notice" role="status">Esta Gift Card ya fue utilizada.</p>@elseif($card->status === 'blocked')<p class="gift-card-operation-notice" role="alert">Esta Gift Card está bloqueada.</p>@endif
        <dl class="hk-detail-list gift-card-batch-summary">
            <div><dt>Identificador</dt><dd>{{ $card->uuid }}</dd></div>
            <div><dt>Lote</dt><dd>{{ $card->batch->batch_reference }}</dd></div>
            <div><dt>Denominación</dt><dd>${{ number_format($card->face_value, 0, ',', '.') }} CLP</dd></div>
            <div><dt>Modalidad</dt><dd>{{ $card->modality === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable' }}</dd></div>
            <div><dt>Estado</dt><dd>{{ $statusLabels[$card->status] ?? $card->status }}</dd></div>
            <div><dt>Saldo disponible</dt><dd>${{ number_format($summary['available'], 0, ',', '.') }} CLP</dd></div>
            <div><dt>Saldo reservado</dt><dd>${{ number_format($summary['reserved'], 0, ',', '.') }} CLP</dd></div>
            <div><dt>Activada</dt><dd>{{ $card->activated_at?->format('d/m/Y H:i') ?? 'Todavía no' }}</dd></div>
            <div>
                <dt>Habilitada para canje</dt>
                <dd>
                    @if($card->status !== 'active' || $summary['available'] === 0)
                        No
                    @elseif($card->modality === 'physical_single_use' && $redemptionEnabled)
                        Sí · canje físico habilitado
                    @elseif($card->modality === 'digital_account_balance' && $digitalRedemptionEnabled && $card->linked_user_id)
                        Sí · autorización del titular requerida
                    @else
                        No · canje deshabilitado
                    @endif
                </dd>
            </div>
        </dl>
        @if($card->sale)<p class="hk-help">Venta registrada por {{ $card->sale->operator?->name ?? 'operador' }} · ATOM {{ $card->sale->atom_reference }} · {{ $card->sale->payment_method }} · conciliación {{ $card->sale->reconciliation_status }}.</p>@endif

        @if($card->modality === 'physical_single_use')
            @if(! $redemptionEnabled)
                <p class="gift-card-operation-notice">El canje presencial está cerrado. ATOM no dispone de un procedimiento confirmado para registrar el importe mixto Gift Card y diferencia; no se aceptarán reservas ni consumos.</p>
            @elseif($card->status === 'active' && $summary['available'] > 0 && ! $redemption)
                <form class="hk-panel gift-card-operation-form" method="post" action="{{ route('housekeeping.gift-cards.cards.redemptions.reserve', $card) }}">
                    @csrf<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <h3>Reservar el valor completo</h3><p>La compra debe ser igual o superior a ${{ number_format($card->face_value, 0, ',', '.') }} CLP. Si es mayor, la diferencia requiere registro separado en ATOM.</p>
                    <div class="hk-field"><label for="sale-total">Total de venta ATOM</label><input id="sale-total" name="sale_total" type="number" min="{{ $card->face_value }}" max="1000000000" step="1" inputmode="numeric" required></div>
                    <button class="hk-button" type="submit">Reservar saldo</button>
                </form>
            @endif
        @else
            <p class="gift-card-operation-notice">El canje digital permanece deshabilitado hasta implementar autorización temporal del titular desde su cuenta. Conocer el QR estático no autoriza un uso.</p>
        @endif

        @if($redemption)
            <section class="hk-panel gift-card-operation-form" aria-labelledby="gift-card-reservation-heading">
                <h3 id="gift-card-reservation-heading">Operación {{ $redemption->status === 'reserved' ? 'reservada' : $redemption->status }}</h3>
                <p>Venta: ${{ number_format($redemption->sale_total, 0, ',', '.') }} · Gift Card reservada: ${{ number_format($redemption->amount_reserved, 0, ',', '.') }} · diferencia: ${{ number_format($redemption->complementary_amount, 0, ',', '.') }}.</p>
                @if($redemption->status === 'reserved' && $redemptionEnabled)
                    <form method="post" action="{{ route('housekeeping.gift-cards.redemptions.confirm', $redemption) }}">
                        @csrf
                        <div class="hk-field"><label for="atom-redemption-reference">Referencia de venta ATOM</label><input id="atom-redemption-reference" name="atom_reference" maxlength="100" required></div>
                        @if($redemption->complementary_amount > 0)<div class="hk-field"><label for="complementary-payment-method">Medio real usado para la diferencia</label><select id="complementary-payment-method" name="complementary_payment_method" required><option value="">Selecciona</option><option value="cash">Efectivo</option><option value="debit">Débito</option><option value="transfer">Transferencia</option></select></div>@endif
                        <label class="gift-card-check"><input type="checkbox" name="verified_in_atom" value="1" required> Confirmo que revisé la venta y el importe en ATOM.</label>
                        <button class="hk-button" type="submit">Confirmar aplicación de ${{ number_format($redemption->amount_reserved, 0, ',', '.') }}</button>
                    </form>
                    <form method="post" action="{{ route('housekeeping.gift-cards.redemptions.release', $redemption) }}" class="gift-card-release-form">
                        @csrf
                        <div class="hk-field"><label for="release-reason">Motivo para liberar</label><input id="release-reason" name="reason" maxlength="500" required></div>
                        <label class="gift-card-check"><input type="checkbox" name="verified_not_sold" value="1" required> Confirmo que verifiqué evidencia de que la venta no se realizó.</label>
                        <button class="hk-secondary" type="submit">Liberar reserva con evidencia</button>
                    </form>
                @elseif($redemption->reconciliation_status === 'review_required')
                    <p class="gift-card-operation-notice" role="status">Consumo registrado. La conciliación con ATOM está pendiente de revisión y no se muestra como completada.</p>
                @endif
            </section>
        @endif

        <section class="gift-card-section" aria-labelledby="gift-card-movements-summary"><div class="gift-card-section-heading"><h3 id="gift-card-movements-summary">Movimientos recientes</h3><a href="{{ route('housekeeping.gift-cards.movements') }}">Ver historial completo</a></div><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Fecha</th><th>Operación</th><th>Importe</th><th>Saldo posterior</th><th>Referencia</th><th>Conciliación</th></tr></thead><tbody>@forelse($movements as $movement)<tr><td>{{ $movement->created_at->format('d/m/Y H:i:s') }}</td><td>{{ str_replace('_', ' ', $movement->type) }}</td><td>${{ number_format($movement->amount_delta, 0, ',', '.') }}</td><td>${{ number_format($movement->balance_after, 0, ',', '.') }}</td><td>{{ $movement->reference ?: '—' }}</td><td>{{ $movement->reconciliation_status }}</td></tr>@empty<tr><td colspan="6">Sin movimientos financieros registrados.</td></tr>@endforelse</tbody></table></div></section>
    </section>
@endif
@endsection
@push('scripts')
    @vite('resources/js/gift-card-scanner.js')
@endpush
