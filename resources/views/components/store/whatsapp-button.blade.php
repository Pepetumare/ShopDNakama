@php
    $contact = $contactSettings ?? app(\App\Support\PublicContactSettings::class)->values();
    $number = $contact['whatsapp_number'];
    $message = rawurlencode('¡Hola! Vengo de shopdnakama.cl y quisiera hacer una consulta.');
@endphp

@if ($contact['whatsapp_enabled'] && is_string($number) && preg_match('/\A[1-9][0-9]{7,14}\z/', $number))
    <a class="store-whatsapp" href="https://wa.me/{{ $number }}?text={{ $message }}" target="_blank"
        rel="noopener noreferrer" aria-label="Contactar por WhatsApp (se abre en una pestaña nueva)">
        <svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true" focusable="false">
            <path
                d="M20.52 3.45A11.87 11.87 0 0 0 12.07 0C5.5 0 .15 5.35.15 11.92c0 2.1.55 4.15 1.59 5.96L.05 24l6.32-1.66a11.91 11.91 0 0 0 5.7 1.45h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.48-8.42ZM12.08 21.78a9.87 9.87 0 0 1-5.04-1.38l-.36-.21-3.75.98 1-3.65-.24-.38a9.87 9.87 0 0 1-1.52-5.22c0-5.46 4.44-9.9 9.91-9.9a9.84 9.84 0 0 1 7 2.9 9.84 9.84 0 0 1 2.9 7c0 5.46-4.45 9.86-9.9 9.86Zm5.43-7.4c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.67-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.08 4.49.71.31 1.27.49 1.7.63.72.23 1.37.2 1.88.12.57-.09 1.76-.72 2.01-1.42.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35Z" />
        </svg>
    </a>
@endif
