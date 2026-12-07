import assert from 'node:assert/strict';
import test from 'node:test';
import categoryIconPicker from '../../resources/js/category-icon-picker.js';

function makePicker() {
    const picker = categoryIconPicker({
        mode: 'icon', selected: 'mangas', icons: [
            { key: 'mangas', label: 'Mangas', url: '/images/iconos/webp/mangas.webp', available: true },
            { key: 'missing', label: 'No disponible', url: null, available: false },
            { key: 'figuras', label: 'Figuras', url: '/images/iconos/webp/figuras.webp', available: true },
        ],
    });
    picker.$nextTick = callback => callback();
    globalThis.document = { getElementById: () => ({ scrollIntoView() {} }) };

    return picker;
}

function keydown(picker, key) {
    let prevented = false;
    let stopped = false;
    picker.handleKeydown({
        key,
        preventDefault() { prevented = true; },
        stopPropagation() { stopped = true; },
    });

    return { prevented, stopped };
}

test('picker opens, navigates with arrows, skips missing assets, and selects with Enter', () => {
    const picker = makePicker();

    keydown(picker, 'ArrowDown');
    assert.equal(picker.open, true);
    assert.equal(picker.activeIndex, 1);
    keydown(picker, 'ArrowDown');
    assert.equal(picker.activeIndex, 3);
    keydown(picker, 'Enter');
    assert.equal(picker.selected, 'figuras');
    assert.equal(picker.mode, 'icon');
    assert.equal(picker.open, false);
});

test('Home and End navigate the list and selecting the empty option chooses none', () => {
    const picker = makePicker();

    keydown(picker, 'End');
    assert.equal(picker.activeIndex, 3);
    keydown(picker, 'Home');
    assert.equal(picker.activeIndex, 0);
    keydown(picker, ' ');
    assert.equal(picker.selected, '');
    assert.equal(picker.mode, 'none');
    assert.equal(picker.open, false);
});

test('Escape closes without changing the selected icon', () => {
    const picker = makePicker();

    picker.openList();
    const result = keydown(picker, 'Escape');

    assert.equal(result.prevented, true);
    assert.equal(result.stopped, true);
    assert.equal(picker.open, false);
    assert.equal(picker.selected, 'mangas');
});
