<section class="shop-container benefits-section" id="nakama">
    <div class="promise-grid">
        <div class="promise yellow"><x-store.icon name="truck" size="38" /><span><strong>Envíos a todo el
                    país</strong><small>Tu pedido llega donde estés</small></span></div>
        <div class="promise red"><x-store.icon name="shield" size="38" /><span><strong>Pagos
                    seguros</strong><small>Paga de forma segura con Mercado Pago</small></span></div>
        <div class="promise green"><x-store.icon name="user" size="38" /><span><strong>Únete a la
                    tripulación</strong><small>Novedades, ofertas y lanzamientos</small></span></div>
    </div><x-store.section-heading>¿Por qué elegir Shop D. Nakama?</x-store.section-heading>
    <div class="why-grid">
        @foreach ([['star', 'Productos de calidad', 'Seleccionados con pasión'], ['user', 'Atención nakama', 'Siempre listos para ayudarte'], ['truck', 'Envíos seguros', 'A todo el país'], ['cube', 'Para tu colección', 'Manga, figuras y accesorios para nakamas']] as [$icon, $title, $description])
            <div class="why-item"><span class="round-icon"><x-store.icon :name="$icon" size="26" /></span>
                <div>
                    <h3>{{ $title }}</h3>
                    <p>{{ $description }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>
