@extends('housekeeping.layout', ['module' => 'categorias'])
@section('title', ($category->exists ? 'Editar categoría' : 'Crear categoría') . ' | Housekeeping')
@section('content')
    @php
        $imageSource = old(
            'image_source',
            $category->image_source ?? ($category->icon_key ? 'icon' : ($category->image ? 'custom' : 'none')),
        );
        $selectedIcon = old('icon_key', $category->icon_key);
        $pickerIcons = collect($icons)
            ->map(
                fn($icon) => [
                    'key' => $icon['key'],
                    'label' => $icon['label'],
                    'url' => $icon['url'],
                    'available' => $icon['available'],
                ],
            )
            ->values()
            ->all();
    @endphp
    <div class="hk-page-heading">
        <p>HOUSEKEEPING / CATEGORÍAS</p>
        <h1>{{ $category->exists ? 'Editar categoría' : 'Crear categoría' }}</h1><span>Los cambios se reflejan en la tienda
            al guardar.</span>
    </div>
    <form class="hk-panel hk-form" method="post" enctype="multipart/form-data"
        action="{{ $category->exists ? route('housekeeping.categories.update', $category) : route('housekeeping.categories.store') }}"
        x-data="categoryIconPicker(@js(['icons' => $pickerIcons, 'mode' => $imageSource, 'selected' => $selectedIcon]))" @click.outside="close()">
        @csrf
        @if ($category->exists)
            @method('PUT')
        @endif
        <div class="hk-form-grid">
            <div class="hk-field"><label for="name">Nombre *</label><input id="name" name="name"
                    value="{{ old('name', $category->name) }}" required maxlength="255"></div>
            <div class="hk-field"><label for="slug">Slug</label><input id="slug" name="slug"
                    value="{{ old('slug', $category->slug) }}" maxlength="255"><small>Si lo dejas vacío, se genera al crear.
                    Al editar se conserva el actual.</small></div>
            <div class="hk-field hk-full"><label for="description">Descripción</label>
                <textarea id="description" name="description" rows="4" maxlength="20000">{{ old('description', $category->description) }}</textarea>
            </div>
            <div class="hk-field"><label for="sort_order">Orden *</label><input id="sort_order" type="number"
                    name="sort_order" value="{{ old('sort_order', $category->sort_order) }}" required min="0"
                    max="2147483647" step="1"><small>Menor número, mayor prioridad.</small></div>
            <div class="hk-field"><label for="image_source">Imagen de categoría *</label><select id="image_source"
                    name="image_source" x-model="mode" required>
                    <option value="icon">Icono del paquete</option>
                    <option value="custom">Imagen personalizada</option>
                    <option value="none">Ninguna imagen</option>
                </select><small>Solo se mostrará una fuente a la vez.</small>
                @error('image_source')
                    <span class="hk-field-errors">{{ $message }}</span>
                @enderror
            </div>

            <div class="hk-field hk-category-icon-picker" x-cloak x-show="mode === 'icon'" @click.outside="close()"
                @keydown.tab="close()">
                <label id="category-icon-label" for="category-icon-trigger">Icono de categoría</label>
                <input type="hidden" name="icon_key" :value="mode === 'icon' ? selected : ''">
                <button id="category-icon-trigger" class="hk-category-icon-trigger" type="button" role="combobox"
                    aria-haspopup="listbox" aria-expanded="false" aria-controls="category-icon-options"
                    aria-labelledby="category-icon-label" :aria-expanded="open"
                    :aria-activedescendant="open ? 'category-icon-option-' + activeIndex : null" @click="toggle()"
                    @keydown="handleKeydown($event)">
                    <img x-show="selectedIcon && selectedIcon.url" :src="selectedIcon?.url || ''" alt=""
                        width="32" height="32">
                    <span class="hk-category-icon-placeholder" x-show="!selectedIcon || !selectedIcon.url"
                        aria-hidden="true"></span>
                    <span class="hk-category-icon-trigger-label" x-text="selectedLabel">Sin icono seleccionado</span>
                    <span class="hk-category-icon-chevron" aria-hidden="true"></span>
                </button>
                <div id="category-icon-options" class="hk-category-icon-options" role="listbox"
                    aria-labelledby="category-icon-label" x-cloak x-show="open">
                    <template x-for="(option, index) in options" :key="option.key || 'none'">
                        <div :id="'category-icon-option-' + index" class="hk-category-icon-option"
                            :class="{
                                'is-selected': isSelected(option),
                                'is-active': activeIndex === index,
                                'is-disabled': !
                                    option.available
                            }"
                            role="option" :aria-selected="isSelected(option)" :aria-disabled="!option.available"
                            @click="choose(option)">
                            <img x-show="option.url" :src="option.url || ''" alt="" width="32" height="32">
                            <span class="hk-category-icon-placeholder" x-show="!option.url" aria-hidden="true"></span>
                            <span class="hk-category-icon-option-label" x-text="option.label"></span>
                            <span class="hk-category-icon-check" x-show="isSelected(option)" aria-hidden="true"></span>
                        </div>
                    </template>
                </div>
                @error('icon_key')
                    <span class="hk-field-errors">{{ $message }}</span>
                @enderror
            </div>

            <div class="hk-field hk-full" x-cloak x-show="mode === 'custom'">
                <label for="image">Imagen personalizada</label>
                <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp"
                    :disabled="mode !== 'custom'">
                <small>JPG, PNG o WebP. Máximo 5 MB. Puedes subir una nueva imagen o volver a usar la que ya estaba
                    guardada.</small>
                @if ($category->image)
                    <div class="hk-category-custom-preview"><x-store.image :path="$category->image" :alt="$category->name" /></div>
                @endif
                @error('image')
                    <span class="hk-field-errors">{{ $message }}</span>
                @enderror
            </div>
        </div>

        @if ($category->image)
            <div class="hk-category-saved-image">
                <p x-show="mode !== 'custom'">La imagen personalizada guardada se conservará, pero no se mostrará mientras
                    elijas otra fuente.</p>
                <label class="hk-checkbox"><input type="checkbox" name="remove_image" value="1"
                        @checked(old('remove_image'))
                        @change="if ($event.target.checked && mode === 'custom') mode = 'none'"> Eliminar la imagen
                    personalizada guardada</label>
            </div>
        @endif
        <input type="hidden" name="is_active" value="0"><label class="hk-checkbox"><input type="checkbox"
                name="is_active" value="1" @checked(old('is_active', $category->is_active))> Categoría activa</label>
        <p class="hk-help">Desactivar una categoría oculta sus productos en la tienda; no los elimina.</p>
        <div class="hk-form-actions"><button class="hk-button" type="submit">Guardar categoría</button><a
                class="hk-secondary" href="{{ route('housekeeping.categories.index') }}">Volver al listado</a></div>
    </form>
@endsection
