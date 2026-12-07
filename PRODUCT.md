# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Principal:** fans, aficionados y coleccionistas de la cultura Geek en general: manga y anime, videojuegos, cómics, películas y series, ciencia ficción y fantasía, figuras, coleccionables, merchandising de personajes y franquicias, y otros intereses relacionados. Estas categorías representan el alcance potencial de la marca; no implican que todas estén disponibles actualmente en el catálogo.
- **Secundarios:** compradores ocasionales, personas que buscan regalos y clientes interesados en productos personalizados.
- **Internos:** el equipo utiliza Housekeeping para tareas administrativas de catálogo, inventario, pedidos, pagos, atención al cliente y solicitudes personalizadas. Estas responsabilidades no implican que existan roles o permisos diferenciados.

## Product Purpose

Shop D. Nakama es una tienda en línea chilena especializada en manga, anime, figuras, coleccionables y merchandising, con capacidad de crecer hacia otras categorías relacionadas con la cultura Geek. Ayuda a encontrar productos, completar colecciones, descubrir novedades, comprar regalos y solicitar productos personalizados. Su principal resultado duradero es facilitar compras completadas mediante una experiencia confiable, intuitiva, accesible y consistente. El descubrimiento del catálogo, las solicitudes personalizadas y la fidelización complementan ese objetivo.

## Positioning

La dirección comercial propuesta combina un catálogo especializado en cultura Geek, una experiencia orientada al coleccionismo, servicios personalizados y una identidad de comunidad vinculada al concepto de «Nakama». La marca busca transmitir conocimiento del rubro, cercanía, autenticidad y confianza. No se establecen exclusividades, garantías, superioridad competitiva ni otras afirmaciones comerciales sin respaldo.

## Operating Context

- Las personas pueden llegar buscando un producto, personaje o franquicia específicos; completar una colección; descubrir artículos; encontrar un regalo; o solicitar un producto personalizado.
- El storefront permite explorar, buscar y filtrar productos; consultar productos y variantes, disponibilidad y precios; usar el carrito y completar el checkout; y gestionar tareas de cuenta como revisar pedidos y favoritos.
- Housekeeping es una superficie operativa independiente. Debe facilitar una gestión eficiente, clara y precisa, con densidad informativa razonable y prevención de errores. Comparte rasgos reconocibles de la identidad corporativa, sin necesidad de replicar la presentación comercial del storefront.
- Es una tienda web en español para el mercado chileno y debe ofrecer una experiencia móvil de alta calidad.

## Capabilities and Constraints

- El código actual confirma catálogo, búsqueda y filtros, páginas de productos y colecciones, carrito, checkout con Mercado Pago, cuentas de clientes, favoritos, consulta de pedidos y solicitudes de productos personalizados. Housekeeping permite administrar productos, categorías, colecciones, existencias, pedidos, clientes, pagos, correos transaccionales, datos de contacto y solicitudes personalizadas.
- Preservar la arquitectura y los componentes existentes de Laravel 12, Blade, Bootstrap, Alpine.js y Vite. No agregar otro framework frontend sin justificación técnica.
- Durante el trabajo visual no cambiar la lógica comercial, los permisos, el inventario, las reservas, los pagos, las migraciones ni las bases de datos.
- Las categorías potenciales futuras no constituyen evidencia de inventario o disponibilidad actuales.

## Brand Commitments

- Preservar el logotipo original sin alterar su dibujo, proporciones ni elementos gráficos.
- Mantener la identidad reconocible basada en verdes, rojos y amarillos. Se permiten ajustes puntuales de combinaciones cuando sean necesarios para accesibilidad, contraste o legibilidad.
- Evaluar las tipografías existentes antes de proponer sustituciones.
- Conservar las referencias actuales a manga y anime como parte de la marca, permitiendo que su identidad más amplia de cultura Geek crezca hacia nuevas categorías, universos, franquicias y productos.
- Personalidad de marca: auténtica, cercana, enérgica, especializada, profesional, confiable, creativa y apasionada por la cultura Geek. Promover pertenencia entre distintas comunidades de fans y coleccionistas.
- Evitar una apariencia infantil, excesivamente corporativa, saturada o genérica. La temática no debe competir con los productos ni privilegiar una franquicia o categoría. Los productos son protagonistas.
- No imponer tendencias ni decoración sin propósito funcional, como glassmorphism, gradientes decorativos, sombras excesivas, tarjetas innecesarias o animaciones sin propósito.

## Evidence on Hand

- El repositorio contiene la aplicación Laravel actual, sus rutas, vistas Blade, recursos y referencias de diseño. El código confirma las capacidades mencionadas; no respalda afirmaciones adicionales de posicionamiento comercial.
- Recurso del logotipo original: `public/logo-transparente-original.png`. Recursos gráficos existentes: `public/images/shop-reference.png` y `public/images/services-reference.png`.
- Referencias visuales estáticas existentes: `design/referencia-home.png`, `design/referencia-catalogo.png` y `design/referencia-servicios.png`. No son capturas verificadas de una tienda en ejecución.
- `docs/audits/IMP-001-informe.md` es una auditoría estática del frontend. Sus observaciones se contrastaron con el código actual, pero el informe no verifica apariencia en ejecución, conformidad formal de accesibilidad, mediciones de rendimiento ni el flujo de compra activo.
- No inventar testimonios, cantidad de clientes, benchmarks, exclusividades, garantías ni afirmaciones competitivas.

## Product Principles

1. Facilitar compras completadas con claridad, confianza, accesibilidad y poca fricción.
2. Ayudar tanto a fans que buscan algo específico como a compradores ocasionales que exploran el catálogo.
3. Admitir un catálogo amplio y creciente de cultura Geek sin convertir una franquicia o categoría en la opción predeterminada para todas las personas.
4. Mantener los servicios personalizados y la fidelización como complemento del recorrido principal de compra.
5. Preservar la veracidad del producto y de la oferta; no prometer inventario, disponibilidad o ventajas competitivas sin respaldo.

## Accessibility & Inclusion

La accesibilidad es una prioridad del producto en el storefront y Housekeeping, junto con navegación clara, disponibilidad y precios comprensibles, uso móvil, interacciones claras y mensajes de error útiles. WCAG 2.2 nivel AA es el objetivo técnico para futuras mejoras. No se debe declarar conformidad hasta completar las verificaciones correspondientes.
