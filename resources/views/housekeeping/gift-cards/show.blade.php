@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Gift Card '.$card->uuid.' | Housekeeping')
@section('content')
<div class="hk-page-heading"><h1>Detalle de Gift Card</h1><span>{{ $card->uuid }} · Lote {{ $card->batch->batch_reference }}</span></div>
@if(session('status'))<p class="hk-success" role="status">{{ session('status') }}</p>@endif
<section class="hk-panel gift-card-private-code" aria-labelledby="gift-card-code-heading"><h2 id="gift-card-code-heading">Código completo · acceso administrativo</h2><p>El acceso a esta ficha se registra en la auditoría. Trata el código como una credencial de canje y no lo compartas en registros o mensajes.</p><code>{{ $code }}</code></section>
<dl class="hk-detail-list gift-card-batch-summary"><div><dt>Denominación</dt><dd>${{ number_format($card->face_value, 0, ',', '.') }} CLP</dd></div><div><dt>Modalidad</dt><dd>{{ $card->modality === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable' }}</dd></div><div><dt>Estado</dt><dd>{{ ['generated' => 'Pendiente de activación', 'active' => 'Activa', 'spent' => 'Agotada', 'blocked' => 'Bloqueada', 'void' => 'Anulada', 'review_required' => 'Revisión financiera'][$card->status] ?? $card->status }}</dd></div><div><dt>Saldo activado</dt><dd>${{ number_format($summary['activated'], 0, ',', '.') }} CLP</dd></div><div><dt>Saldo disponible</dt><dd>${{ number_format($summary['available'], 0, ',', '.') }} CLP</dd></div><div><dt>Saldo reservado</dt><dd>${{ number_format($summary['reserved'], 0, ',', '.') }} CLP</dd></div><div><dt>Cuenta vinculada</dt><dd>{{ $card->linked_user_id ? 'Sí' : 'No' }}</dd></div><div><dt>Creada</dt><dd>{{ $card->created_at->format('d/m/Y H:i') }}</dd></div><div><dt>Activada</dt><dd>{{ $card->activated_at?->format('d/m/Y H:i') ?? 'Todavía no' }}</dd></div></dl>

@if($card->status === 'generated')
    <form class="hk-panel gift-card-operation-form" method="post" action="{{ route('housekeeping.gift-cards.cards.activate', $card) }}">
        @csrf<input type="hidden" name="idempotency_key" value="{{ $activationKey }}">
        <h2>Vender / activar Gift Card</h2>
        <p>Valor fijo: <strong>${{ number_format($card->face_value, 0, ',', '.') }} CLP</strong>. Housekeeping registra la venta ya verificada; no procesa pagos ni se integra con ATOM.</p>
        <div class="gift-card-operation-fields">
            <div class="hk-field"><label for="activation-payment-method">Medio de pago registrado</label><select id="activation-payment-method" name="payment_method" required><option value="">Selecciona el medio real</option><option value="cash">Efectivo</option><option value="debit">Débito</option><option value="transfer">Transferencia</option></select></div>
            <div class="hk-field"><label for="activation-atom-reference">Referencia de venta ATOM</label><input id="activation-atom-reference" name="atom_reference" maxlength="100" required></div>
            <div class="hk-field gift-card-operation-full"><label for="activation-observation">Observación administrativa (opcional)</label><textarea id="activation-observation" name="observation" maxlength="500" rows="2"></textarea></div>
        </div>
        <label class="gift-card-check"><input type="checkbox" name="verified_in_atom" value="1" required> Confirmo que revisé la venta y el cobro en ATOM antes de activar.</label>
        <button class="hk-button" type="submit">Confirmar venta y activar ${{ number_format($card->face_value, 0, ',', '.') }}</button>
    </form>
@elseif($card->sale)
    <section class="hk-panel gift-card-operation-form" aria-labelledby="gift-card-sale-heading"><h2 id="gift-card-sale-heading">Venta de activación registrada</h2><dl class="gift-card-sale-details"><div><dt>Importe nominal</dt><dd>${{ number_format($card->sale->amount, 0, ',', '.') }} CLP</dd></div><div><dt>Medio registrado</dt><dd>{{ ['cash' => 'Efectivo', 'debit' => 'Débito', 'transfer' => 'Transferencia'][$card->sale->payment_method] ?? $card->sale->payment_method }}</dd></div><div><dt>Referencia ATOM</dt><dd>{{ $card->sale->atom_reference }}</dd></div><div><dt>Operador</dt><dd>{{ $card->sale->operator?->name ?? 'Cuenta registrada' }}</dd></div><div><dt>Fecha registrada</dt><dd>{{ $card->sale->sold_at->format('d/m/Y H:i:s') }}</dd></div><div><dt>Estado de registro</dt><dd>Verificado manualmente por operador</dd></div></dl><p>Este registro es una constancia administrativa; el cobro se procesa fuera de Housekeeping.</p></section>
@endif

@if(in_array($card->status, ['generated', 'active'], true))
    <form class="hk-panel gift-card-guard-form" method="post" action="{{ route('housekeeping.gift-cards.cards.block', $card) }}">
        @csrf<h2>Bloquear tarjeta</h2><div class="hk-field"><label for="block-reason">Motivo</label><input id="block-reason" name="reason" maxlength="500" required></div><label class="gift-card-check"><input type="checkbox" name="confirm" value="1" required> Confirmo el bloqueo de esta Gift Card.</label><button class="hk-secondary" type="submit">Bloquear Gift Card</button>
    </form>
@elseif($card->status === 'blocked')
    <form class="hk-panel gift-card-guard-form" method="post" action="{{ route('housekeeping.gift-cards.cards.unblock', $card) }}">
        @csrf<h2>Desbloquear tarjeta</h2><div class="hk-field"><label for="unblock-reason">Motivo</label><input id="unblock-reason" name="reason" maxlength="500" required></div><label class="gift-card-check"><input type="checkbox" name="confirm" value="1" required> Confirmo que corresponde reactivar el estado previo.</label><button class="hk-button" type="submit">Desbloquear Gift Card</button>
    </form>
@endif

@if($card->modality === 'physical_single_use')
    <p class="gift-card-operation-notice">El canje presencial está cerrado hasta aprobar cómo se registrará en ATOM la Gift Card y cualquier diferencia de pago.</p>
@else
    <p class="gift-card-operation-notice">El canje digital está deshabilitado hasta contar con autorización segura del titular. Un QR estático por sí solo no autoriza un consumo.</p>
@endif

<div class="gift-card-actions gift-card-download-actions"><a class="hk-button" href="{{ route('housekeeping.gift-cards.cards.front', $card) }}">Descargar frente PNG</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.cards.back', $card) }}">Descargar reverso PNG</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.cards.pdf', $card) }}">Descargar PDF individual · frente y reverso</a></div><p class="gift-card-print-note">Para imprimir un lote sobre las mismas hojas, utiliza los PDFs separados y la calibración en el detalle del lote.</p>

<section class="gift-card-section" aria-labelledby="gift-card-ledger-heading"><div class="gift-card-section-heading"><h2 id="gift-card-ledger-heading">Libro de movimientos</h2><a href="{{ route('housekeeping.gift-cards.movements') }}">Ver historial completo</a></div><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Fecha</th><th>Operación</th><th>Importe</th><th>Saldo posterior</th><th>Referencia</th><th>Conciliación</th></tr></thead><tbody>@forelse($movements as $movement)<tr><td>{{ $movement->created_at->format('d/m/Y H:i:s') }}</td><td>{{ str_replace('_', ' ', $movement->type) }}</td><td>${{ number_format($movement->amount_delta, 0, ',', '.') }}</td><td>${{ number_format($movement->balance_after, 0, ',', '.') }}</td><td>{{ $movement->reference ?: '—' }}</td><td>{{ $movement->reconciliation_status }}</td></tr>@empty<tr><td colspan="6">Sin movimientos financieros registrados.</td></tr>@endforelse</tbody></table></div></section>

<section class="gift-card-section" aria-labelledby="gift-card-events-heading"><div class="gift-card-section-heading"><h2 id="gift-card-events-heading">Auditoría</h2><span>Sin códigos completos en el registro.</span></div><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Evento</th><th>Operador</th><th>Fecha</th><th>Detalle</th></tr></thead><tbody>@forelse($card->adminEvents->sortByDesc('created_at') as $event)<tr><td>{{ str_replace('_', ' ', $event->event) }}</td><td>{{ $event->actor?->name ?? 'Sistema' }}</td><td>{{ $event->created_at->format('d/m/Y H:i:s') }}</td><td>{{ $event->details ? json_encode($event->details, JSON_UNESCAPED_UNICODE) : '—' }}</td></tr>@empty<tr><td colspan="4">Sin eventos administrativos.</td></tr>@endforelse</tbody></table></div></section>
<a class="hk-secondary" href="{{ route('housekeeping.gift-cards.batches.show', $card->batch) }}">Volver al lote</a>
@endsection
