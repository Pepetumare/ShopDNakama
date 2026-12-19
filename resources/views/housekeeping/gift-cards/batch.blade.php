@extends('housekeeping.layout', ['module' => 'gift-cards'])
@section('title', 'Lote '.$batch->batch_reference.' | Housekeeping')
@section('content')
<div class="hk-toolbar gift-card-toolbar"><div class="hk-page-heading"><h1>{{ $batch->batch_reference }}</h1><span>{{ $batch->modality === 'physical_single_use' ? 'Física · un uso' : 'Digital · saldo reutilizable' }} · cada tarjeta permanece pendiente de activación.</span></div><div class="gift-card-actions"><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.batches.zip', $batch) }}">ZIP de imágenes</a><a class="hk-secondary" href="{{ route('housekeeping.gift-cards.batches.pdf', $batch) }}">PDF combinado</a></div></div>
<dl class="hk-detail-list gift-card-batch-summary"><div><dt>Denominación</dt><dd>${{ number_format($batch->unit_face_value, 0, ',', '.') }} CLP</dd></div><div><dt>Cantidad</dt><dd>{{ $batch->cards_count }}</dd></div><div><dt>Valor nominal</dt><dd>${{ number_format($batch->nominal_total, 0, ',', '.') }} CLP · no activado</dd></div><div><dt>Creado por</dt><dd>{{ $batch->creator->name }}</dd></div><div><dt>Fecha</dt><dd>{{ $batch->created_at->format('d/m/Y H:i') }}</dd></div><div><dt>Descripción interna</dt><dd>{{ $batch->description ?: '—' }}</dd></div></dl>

<section class="hk-panel gift-card-print-panel" aria-labelledby="gift-card-print-heading">
    <div class="gift-card-section-heading"><div><h2 id="gift-card-print-heading">Impresión manual a doble cara</h2><p>Impresora de referencia: Epson EcoTank ET-8550. Cada página lleva dos tarjetas de 85,6 × 54 mm, separadas 4 mm.</p></div></div>
    <div class="gift-card-print-summary" aria-label="Vista esquemática: dos tarjetas verticales por hoja">
        <span class="gift-card-print-sheet-label">{{ $paperProfiles[$printProfile['paper_profile']]['label'] }} · vertical</span>
        <div class="gift-card-print-sheet"><span>A</span><span>B</span></div>
        <p>Frente: A arriba, B abajo. El reverso conserva el identificador de cada tarjeta y aplica el volteo elegido.</p>
    </div>
    <form class="gift-card-print-form" method="post" action="{{ route('housekeeping.gift-cards.batches.print-profile', $batch) }}">
        @csrf
        <div class="gift-card-print-fields">
            <div class="hk-field"><label for="paper_profile">Formato de papel</label><select id="paper_profile" name="paper_profile" required>@foreach($paperProfiles as $key => $paper)<option value="{{ $key }}" @selected(old('paper_profile', $printProfile['paper_profile']) === $key)>{{ $paper['label'] }} · {{ number_format($paper['width_mm'], 1, ',', '.') }} × {{ number_format($paper['height_mm'], 1, ',', '.') }} mm</option>@endforeach</select></div>
            <div class="hk-field"><label for="flip_mode">Volteo manual de la hoja</label><select id="flip_mode" name="flip_mode" required>@foreach($flipModes as $key => $label)<option value="{{ $key }}" @selected(old('flip_mode', $printProfile['flip_mode']) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="hk-field"><label for="offset_x_mm">Ajuste horizontal del reverso (mm)</label><input id="offset_x_mm" name="offset_x_mm" type="number" min="-{{ $offsetLimit }}" max="{{ $offsetLimit }}" step="0.25" value="{{ old('offset_x_mm', $printProfile['offset_x_mm']) }}" required><small>Pasos de 0,25 mm. Máximo ±{{ $offsetLimit }} mm.</small></div>
            <div class="hk-field"><label for="offset_y_mm">Ajuste vertical del reverso (mm)</label><input id="offset_y_mm" name="offset_y_mm" type="number" min="-{{ $offsetLimit }}" max="{{ $offsetLimit }}" step="0.25" value="{{ old('offset_y_mm', $printProfile['offset_y_mm']) }}" required><small>Pasos de 0,25 mm. Máximo ±{{ $offsetLimit }} mm.</small></div>
        </div>
        <div class="gift-card-print-toggles">
            <label><input type="hidden" name="rotate_180" value="0"><input type="checkbox" name="rotate_180" value="1" @checked((bool)old('rotate_180', $printProfile['rotate_180']))> Girar 180° el contenido del reverso</label>
            <label><input type="hidden" name="reverse_page_order" value="0"><input type="checkbox" name="reverse_page_order" value="1" @checked((bool)old('reverse_page_order', $printProfile['reverse_page_order']))> Invertir el orden de páginas del PDF de reversos</label>
            <label><input type="hidden" name="cut_guides" value="0"><input type="checkbox" name="cut_guides" value="1" @checked((bool)old('cut_guides', $printProfile['cut_guides']))> Incluir guías de corte</label>
        </div>
        @if($errors->any())<div class="gift-card-print-errors" role="alert"><p>Revisa los ajustes de impresión:</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="hk-form-actions"><button class="hk-button" type="submit">Guardar perfil de impresión</button><span>El perfil queda guardado en almacenamiento privado de este servidor.</span></div>
    </form>
    <div class="gift-card-print-actions" aria-label="Descargas para impresión">
        <a class="hk-button" href="{{ route('housekeeping.gift-cards.batches.pdf.fronts', $batch) }}">Descargar frentes</a>
        <a class="hk-button" href="{{ route('housekeeping.gift-cards.batches.pdf.backs', $batch) }}">Descargar reversos</a>
        <a class="hk-secondary" href="{{ route('housekeeping.gift-cards.batches.calibration.front', $batch) }}">Calibrar impresión · frente</a>
        <a class="hk-secondary" href="{{ route('housekeeping.gift-cards.batches.calibration.back', $batch) }}">Calibrar impresión · reverso</a>
    </div>
    <ol class="gift-card-print-steps">
        <li>Guarda el perfil y descarga los dos archivos de calibración. Imprime el frente de prueba al 100 %, con tamaño real y sin ajustar a página.</li>
        <li>Deja secar la tinta. Da vuelta esa misma hoja según el eje seleccionado e imprime el reverso de prueba. Comprueba la alineación a contraluz y ajusta X/Y o la rotación.</li>
        <li>Cuando la prueba física coincida, imprime el PDF de frentes del lote. Vuelve a cargar esas mismas hojas y luego imprime el PDF de reversos. Si la ET-8550 cambia el orden de la pila, activa la inversión del orden de páginas para reversos.</li>
        <li>Selecciona 100 % / tamaño real en ambos diálogos. Desactiva “Ajustar”, “Reducir páginas grandes” y cualquier escalado. Recorta por las marcas exteriores.</li>
    </ol>
    <p class="gift-card-print-warning">La orientación de reintroducción depende de cómo alimente el papel cada impresora. No se considera calibrada hasta comprobar físicamente frente y reverso sobre la misma hoja.</p>
</section>

<section class="gift-card-section" aria-labelledby="gift-card-batch-cards"><div class="gift-card-section-heading"><h2 id="gift-card-batch-cards">Tarjetas del lote</h2><span>Los códigos se muestran parcialmente aquí.</span></div><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Identificador</th><th>Código</th><th>Estado</th><th>Creación</th><th></th></tr></thead><tbody>@foreach($cards as $card)<tr><td>{{ $card->uuid }}</td><td>•••• {{ $card->code_last_four }}</td><td>Generada · pendiente de activación</td><td>{{ $card->created_at->format('d/m/Y H:i') }}</td><td><a href="{{ route('housekeeping.gift-cards.cards.show', $card) }}">Detalle y reimpresión</a></td></tr>@endforeach</tbody></table></div><x-housekeeping.pagination :paginator="$cards" /></section>
<section class="gift-card-section" aria-labelledby="gift-card-batch-events"><div class="gift-card-section-heading"><h2 id="gift-card-batch-events">Historial administrativo del lote</h2><span>No se registran códigos en los eventos.</span></div><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Evento</th><th>Operador</th><th>Fecha</th><th>Detalle</th></tr></thead><tbody>@forelse($batch->adminEvents->sortByDesc('created_at') as $event)<tr><td>{{ str_replace('_', ' ', $event->event) }}</td><td>{{ $event->actor?->name ?? 'Sistema' }}</td><td>{{ $event->created_at->format('d/m/Y H:i:s') }}</td><td>{{ $event->details ? json_encode($event->details, JSON_UNESCAPED_UNICODE) : '—' }}</td></tr>@empty<tr><td colspan="4">Sin eventos administrativos.</td></tr>@endforelse</tbody></table></div></section>
<a class="hk-secondary" href="{{ route('housekeeping.gift-cards.index') }}">Volver a Gift Cards</a>
@endsection
