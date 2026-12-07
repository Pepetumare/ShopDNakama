export default (config) => ({
    icons: config.icons || [],
    mode: config.mode || 'none',
    selected: config.selected || '',
    open: false,
    activeIndex: 0,
    get options() {
        return [
            { key: '', label: 'Sin icono seleccionado', url: null, available: true },
            ...this.icons,
        ];
    },
    get selectedIcon() {
        return this.icons.find(icon => icon.key === this.selected) || null;
    },
    get selectedLabel() {
        if (!this.selected) return 'Sin icono seleccionado';
        if (!this.selectedIcon) return 'Icono no disponible';
        return this.selectedIcon.url ? this.selectedIcon.label : `${this.selectedIcon.label} · imagen no disponible`;
    },
    isSelected(option) {
        return option.key === this.selected;
    },
    toggle() {
        this.open ? this.close() : this.openList();
    },
    openList() {
        this.open = true;
        const selectedIndex = this.options.findIndex(option => option.key === this.selected && option.available);
        this.activeIndex = selectedIndex >= 0 ? selectedIndex : 0;
        this.$nextTick(() => this.scrollActiveOption());
    },
    close() {
        this.open = false;
    },
    move(direction) {
        if (!this.open) {
            this.openList();
            return;
        }

        const options = this.options;
        for (let step = 0; step < options.length; step++) {
            this.activeIndex = (this.activeIndex + direction + options.length) % options.length;
            if (options[this.activeIndex].available) break;
        }
        this.scrollActiveOption();
    },
    moveToEdge(edge) {
        this.open = true;
        const options = this.options;
        const indices = edge === 'last' ? options.map((_, index) => index).reverse() : options.map((_, index) => index);
        this.activeIndex = indices.find(index => options[index].available) ?? 0;
        this.$nextTick(() => this.scrollActiveOption());
    },
    scrollActiveOption() {
        document.getElementById(`category-icon-option-${this.activeIndex}`)?.scrollIntoView({ block: 'nearest' });
    },
    choose(option) {
        if (!option.available) return;
        this.selected = option.key;
        this.mode = option.key ? 'icon' : 'none';
        this.close();
    },
    chooseActive() {
        const option = this.options[this.activeIndex];
        if (option) this.choose(option);
    },
    handleKeydown(event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            this.move(event.key === 'ArrowDown' ? 1 : -1);
            return;
        }

        if (event.key === 'Home' || event.key === 'End') {
            event.preventDefault();
            this.moveToEdge(event.key === 'End' ? 'last' : 'first');
            return;
        }

        if (event.key === 'Escape' && this.open) {
            event.preventDefault();
            event.stopPropagation();
            this.close();
            return;
        }

        if (event.key === 'Enter' || event.key === ' ' || event.key === 'Spacebar') {
            event.preventDefault();
            if (this.open) this.chooseActive();
            else this.openList();
        }
    },
});
