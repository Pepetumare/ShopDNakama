@php($navigationCategories = \App\Models\Category::storefront()->orderBy('sort_order')->orderBy('name')->get())
@php($contact = $contactSettings ?? app(\App\Support\PublicContactSettings::class)->values())
<footer class="shop-footer" id="contacto">
    <div class="shop-container footer-grid">
        <div class="footer-brand"><a href="{{ route('home') }}">@if ($storefrontBranding->logo()['custom'])<img class="brand-logo--custom" src="{{ $storefrontBranding->logo()['url'] }}" alt="">@else<x-store.art :x="30" :y="42"
                    :w="113" :h="113" label="Shop D. Nakama" />@endif<strong>SHOP D. NAKAMA</strong></a>
            <p>Anime · Manga · Figuras · Merch · Cultura Geek<br>Más que una tienda, somos una comunidad de
                nakamas.<br>Productos que conectan con tus pasiones.</p>
        </div>
        <div>
            <h2>Enlaces</h2>
            <div class="footer-links"><a href="{{ route('home') }}">Inicio</a><a
                    href="{{ route('catalogo') }}">Catálogo</a>
                @foreach ($navigationCategories as $category)
                    <a href="{{ route('catalogo', ['categoria' => $category->slug]) }}">{{ $category->name }}</a>
                @endforeach
                <a href="{{ route('catalogo', ['categoria' => 'ofertas']) }}">Ofertas</a>
            </div>
        </div>
        <div>
            <h2>Información</h2>
            <p>Envíos a todo Chile<br>Productos originales<br>Manga, figuras y accesorios<br>Hecho para verdaderos
                nakamas</p>
        </div>
        <div class="footer-contact">
            <h2>Contacto</h2>
            <p class="footer-contact-address"><x-store.icon name="pin" size="16" /> <span>{{ $contact['address'] }}</span></p>
            @if (filled($contact['directions_url']))
                <a class="footer-map-link" href="{{ $contact['directions_url'] }}" target="_blank" rel="noopener noreferrer">Ver ubicación en Google Maps</a>
            @endif
            <nav class="footer-social-links" aria-label="Redes sociales y contacto">
                @foreach ($contact['social_links'] as $network => $social)
                    @if ($social['enabled'] && filled($social['url']))
                        <a class="footer-social-link footer-social-link--{{ $network }}" href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social['label'] }} (se abre en una pestaña nueva)">
                            @if ($network === 'instagram')
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="18" cy="6" r=".8" fill="currentColor" stroke="none"/></svg>
                            @elseif ($network === 'facebook')
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M14 21v-8h3l.5-4H14V7c0-1.2.4-2 2-2h2V1.4C17.3 1.2 16.2 1 15 1c-3.5 0-5.5 2.1-5.5 5.8V9H6v4h3.5v8H14Z" fill="currentColor" stroke="none"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M16.7 2c.3 2.4 1.7 3.8 4.1 4v4.1a10.7 10.7 0 0 1-4.1-1.2v7.3c0 4.4-4.8 7.2-8.7 4.9-3.7-2.2-3.1-7.7.8-9.1a6.1 6.1 0 0 1 3.8-.1v4.2c-1.7-.6-3.5-.5-4 1.1-.5 1.5.8 2.8 2.2 2.6 1.5-.2 1.8-1.4 1.8-2.8V2h4.1Z" fill="currentColor" stroke="none"/></svg>
                            @endif
                        </a>
                    @endif
                @endforeach
                @if ($contact['whatsapp_enabled'] && filled($contact['whatsapp_number']))
                    <a class="footer-social-link footer-social-link--whatsapp" href="https://wa.me/{{ $contact['whatsapp_number'] }}?text={{ rawurlencode('¡Hola! Vengo de Shop D. Nakama y quisiera hacer una consulta.') }}" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp (se abre en una pestaña nueva)">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.52 3.45A11.87 11.87 0 0 0 12.07 0C5.5 0 .15 5.35.15 11.92c0 2.1.55 4.15 1.59 5.96L.05 24l6.32-1.66a11.91 11.91 0 0 0 5.7 1.45h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.48-8.42ZM12.08 21.78a9.87 9.87 0 0 1-5.04-1.38l-.36-.21-3.75.98 1-3.65-.24-.38a9.87 9.87 0 0 1-1.52-5.22c0-5.46 4.44-9.9 9.91-9.9a9.84 9.84 0 0 1 7 2.9 9.84 9.84 0 0 1 2.9 7c0 5.46-4.45 9.86-9.9 9.86Zm5.43-7.4c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.67-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.08 4.49.71.31 1.27.49 1.7.63.72.23 1.37.2 1.88.12.57-.09 1.76-.72 2.01-1.42.25-.7.17-1.3.17-1.42-.07-.12-.27-.2-.57-.35Z" fill="currentColor" stroke="none"/></svg>
                    </a>
                @endif
            </nav>
        </div>
    </div>
</footer>
