@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Gift Cards | Housekeeping')
@section('content')
<div class="hk-toolbar gift-card-toolbar"><div class="hk-page-heading"><h1>Gift Cards</h1><span>Gestión, activación verificada y control del saldo. Las nuevas tarjetas quedan pendientes.</span></div><div class="gift-card-actions"><a class="hk-button" href="{{ route('housekeeping.gift-cards.scan') }}">Escanear / Canjear</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.movements') }}">Movimientos</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.pending') }}">Operaciones pendientes</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.create') }}">Crear lote</a></div></div>

<section class="gift-card-stats" aria-label="Resumen de Gift Cards">
    <div class="hk-stat"><span>Generadas</span><strong>{{ number_format($stats['generated'], 0, ',', '.') }}</strong><small>Pendientes de activación</small></div>
    <div class="hk-stat"><span>Activas</span><strong>{{ number_format($stats['active'], 0, ',', '.') }}</strong><small>Canje habilitado en fase posterior</small></div>
    <div class="hk-stat"><span>Agotadas</span><strong>{{ number_format($stats['spent'], 0, ',', '.') }}</strong><small>Sin canje habilitado en esta fase</small></div>
    <div class="hk-stat"><span>Bloqueadas</span><strong>{{ number_format($stats['blocked'], 0, ',', '.') }}</strong><small>Revisión posterior</small></div>
    <div class="hk-stat"><span>Valor nominal generado</span><strong>${{ number_format($stats['nominal_emitted'], 0, ',', '.') }}</strong><small>No es ingreso ni saldo activo</small></div>
    <div class="hk-stat"><span>Nominal activado</span><strong>${{ number_format($stats['activated_nominal'], 0, ',', '.') }}</strong><small>Solo tras activación autorizada</small></div>
    <div class="hk-stat"><span>Canjes de hoy</span><strong>0</strong><small>El canje aún no está habilitado</small></div>
    <div class="hk-stat"><span>Revisión financiera</span><strong>{{ number_format($stats['pending_review'], 0, ',', '.') }}</strong><small>Operaciones pendientes</small></div>
</section>

<section class="gift-card-section" aria-labelledby="gift-card-batches-title">
    <div class="gift-card-section-heading"><h2 id="gift-card-batches-title">Lotes generados</h2><span>Valor nominal separado de fondos activados</span></div>
    <div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Lote</th><th>Diseño y valor</th><th>Modalidad</th><th>Cantidad</th><th>Valor nominal</th><th>Creado</th><th></th></tr></thead><tbody>
    @forelse($batches as $batch)<tr><td><strong>{{ $batch->batch_reference }}</strong><br><small>{{ $batch->description ?: 'Sin descripción interna' }}</small></td><td>${{ number_format($batch->unit_face_value, 0, ',', '.') }} CLP</td><td>{{ $batch->modality === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable' }}</td><td>{{ $batch->cards_count }}</td><td>${{ number_format($batch->nominal_total, 0, ',', '.') }} CLP<br><small>No activado por generar</small></td><td>{{ $batch->created_at->format('d/m/Y H:i') }}</td><td><a href="{{ route('housekeeping.gift-cards.batches.show', $batch) }}">Ver lote</a></td></tr>@empty<tr><td colspan="7">Aún no se han generado lotes. Al crear uno, sus tarjetas no quedarán activas.</td></tr>@endforelse
    </tbody></table></div>
    <x-housekeeping.pagination :paginator="$batches" />
</section>

<section class="gift-card-section" aria-labelledby="gift-card-list-title">
    <div class="gift-card-section-heading"><h2 id="gift-card-list-title">Tarjetas</h2><span>El código completo solo se revela en la ficha administrativa individual.</span></div>
    <form class="hk-panel gift-card-search" method="post" action="{{ route('housekeeping.gift-cards.search') }}">
        @csrf
        <div class="hk-field"><label for="gift-card-q">Código exacto o referencia de lote</label><input id="gift-card-q" name="q" autocomplete="off" maxlength="64"></div>
        <div class="hk-field"><label for="gift-card-modality">Modalidad</label><select id="gift-card-modality" name="modality"><option value="">Todas</option><option value="physical_single_use" @selected(request('modality') === 'physical_single_use')>Física · un uso</option><option value="digital_account_balance" @selected(request('modality') === 'digital_account_balance')>Digital · saldo</option></select></div>
        <div class="hk-field"><label for="gift-card-status">Estado</label><select id="gift-card-status" name="status"><option value="">Todos</option>@foreach(['generated' => 'Generada', 'active' => 'Activa', 'spent' => 'Agotada', 'blocked' => 'Bloqueada', 'void' => 'Anulada', 'review_required' => 'Revisión pendiente'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <button class="hk-button" type="submit">Buscar</button>
    </form>
    @if(session('gift-card-search-error'))<p class="hk-errors" role="alert">{{ session('gift-card-search-error') }}</p>@endif
    @if($hasSearch)<form method="post" action="{{ route('housekeeping.gift-cards.search.clear') }}" class="gift-card-clear-search">@csrf<p>Filtro privado aplicado. Solo se conserva una huella HMAC, no el código.</p><button class="hk-secondary" type="submit">Limpiar búsqueda</button></form>@endif
    <div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Identificador</th><th>Lote</th><th>Valor</th><th>Modalidad</th><th>Estado</th><th>Código</th><th>Creada</th><th></th></tr></thead><tbody>
    @forelse($cards as $card)<tr><td><strong>{{ $card->uuid }}</strong></td><td>{{ $card->batch->batch_reference }}</td><td>${{ number_format($card->face_value, 0, ',', '.') }}</td><td>{{ $card->modality === 'physical_single_use' ? 'Física' : 'Digital' }}</td><td><span class="gift-card-state gift-card-state--{{ $card->status }}">{{ ['generated' => 'Generada', 'active' => 'Activa', 'spent' => 'Agotada', 'blocked' => 'Bloqueada', 'void' => 'Anulada', 'review_required' => 'Revisión'][$card->status] ?? $card->status }}</span></td><td>•••• {{ $card->code_last_four }}</td><td>{{ $card->created_at->format('d/m/Y H:i') }}</td><td><a href="{{ route('housekeeping.gift-cards.cards.show', $card) }}">Detalle</a></td></tr>@empty<tr><td colspan="8">No hay Gift Cards que coincidan con la búsqueda.</td></tr>@endforelse
    </tbody></table></div>
    <x-housekeeping.pagination :paginator="$cards" />
</section>
<p class="hk-help">La activación registra una venta revisada manualmente en ATOM y no procesa el cobro. El canje sigue cerrado hasta aprobar su conciliación con ATOM y la autorización segura de tarjetas digitales.</p>
@endsection
