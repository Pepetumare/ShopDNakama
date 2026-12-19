@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Crear lote de Gift Cards | Housekeeping')
@section('content')
<div class="hk-page-heading"><h1>Crear lote de Gift Cards</h1><span>El lote conserva las tarjetas pendientes. Generarlo no equivale a venderlas ni activarlas.</span></div>
<form class="hk-panel hk-form gift-card-create-form" method="post" action="{{ route('housekeeping.gift-cards.batches.store') }}">
    @csrf
    <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
    <div class="hk-form-grid">
        <div class="hk-field"><label for="template_id">Diseño y denominación</label><select id="template_id" name="template_id" required data-gift-card-template>@foreach($templates as $template)<option value="{{ $template->id }}" data-value="{{ $template->face_value }}" data-image="{{ asset($template->front_image_path) }}" data-mode="{{ $template->modality }}" @selected((string)old('template_id') === (string)$template->id)>${{ number_format($template->face_value, 0, ',', '.') }} CLP · {{ $template->modality === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable' }}</option>@endforeach</select><small>Solo denominaciones con diseño oficial disponible. La tarjeta para polera personalizada no se emite aquí.</small></div>
        <div class="hk-field"><label for="quantity">Cantidad</label><input id="quantity" name="quantity" type="number" inputmode="numeric" min="1" max="{{ $limit }}" step="1" value="{{ old('quantity', 1) }}" required data-gift-card-quantity><small>Máximo {{ $limit }} tarjetas por solicitud.</small></div>
        <div class="hk-field"><label for="description">Identificador interno del lote (opcional)</label><input id="description" name="description" maxlength="160" value="{{ old('description') }}" placeholder="Ej.: Feria de diciembre"></div>
    </div>
    <div class="gift-card-preview-row"><div class="gift-card-preview"><img data-gift-card-preview src="{{ asset($templates->first()?->front_image_path ?? 'giftcards/008_Giftcard_10000.png') }}" alt="Vista previa del frente oficial de la Gift Card seleccionada"></div><dl class="gift-card-estimate"><div><dt>Modalidad</dt><dd data-gift-card-mode></dd></div><div><dt>Valor unitario</dt><dd data-gift-card-unit></dd></div><div><dt>Valor nominal del lote</dt><dd data-gift-card-total role="status" aria-live="polite"></dd></div><p>Este valor es informativo. No registra un ingreso ni activa fondos.</p></dl></div>
    <div class="hk-form-actions"><button class="hk-button" type="submit">Generar lote</button><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.index') }}">Cancelar</a></div>
</form>
<section class="hk-panel gift-card-print-note" aria-labelledby="gift-card-print-title"><h2 id="gift-card-print-title">Impresión</h2><p>La impresión está preparada para papel 10 × 15 cm: dos tarjetas de {{ config('gift_cards.card_width_mm') }} × {{ config('gift_cards.card_height_mm') }} mm por hoja, con 4 mm de separación. En el detalle del lote puedes calibrar y descargar los PDFs independientes de frentes y reversos para impresión manual sobre las mismas hojas.</p><p>Antes de imprimir el lote, calibra la orientación y el registro en la Epson EcoTank ET-8550. Selecciona “tamaño real” al 100 % y guarda las descargas de forma segura.</p></section>
@endsection
@push('scripts')
<script>
(() => {
    const template = document.querySelector('[data-gift-card-template]');
    const quantity = document.querySelector('[data-gift-card-quantity]');
    if (!template || !quantity) return;
    const preview = document.querySelector('[data-gift-card-preview]');
    const mode = document.querySelector('[data-gift-card-mode]');
    const unit = document.querySelector('[data-gift-card-unit]');
    const total = document.querySelector('[data-gift-card-total]');
    const money = value => '$' + Number(value).toLocaleString('es-CL') + ' CLP';
    const update = () => {
        const option = template.selectedOptions[0];
        const faceValue = Number(option?.dataset.value || 0);
        const count = Math.max(0, Math.min({{ $limit }}, Number(quantity.value || 0)));
        preview.src = option?.dataset.image || preview.src;
        mode.textContent = option?.dataset.mode === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable';
        unit.textContent = money(faceValue);
        total.textContent = money(faceValue * count);
    };
    template.addEventListener('change', update);
    quantity.addEventListener('input', update);
    update();
})();
</script>
@endpush
