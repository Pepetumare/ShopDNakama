# IMP-001 — Informe de auditoría visual de Shop D. Nakama

**Fecha:** 5 de diciembre de 2026  
**Alcance:** reconocimiento del frontend existente y auditoría visual estática del código y de las referencias gráficas disponibles.  
**Estado:** diagnóstico y propuestas; no se implementaron correcciones.

## 1. Diagnóstico visual general

El proyecto cuenta con una identidad reconocible y aplicada de forma amplia: verde, rojo y amarillo; logotipo circular y wordmark propios; Roboto Condensed y Kalam; motivos de cultura japonesa; y fotografía/ilustración compuesta en `public/images/shop-reference.png`. La home y el catálogo tienen una estructura de comercio electrónico clara, y la base ya contempla variantes móviles, controles etiquetados y componentes Blade reutilizables.

La deuda está principalmente en la consistencia y el detalle: reglas añadidas por capas en una hoja de estilos extensa, pequeñas divergencias de paleta y tipografía entre layouts, lectura de texto muy pequeño en móviles y al menos un enlace cuyo nombre accesible desaparece al ocultar su texto. Los fondos gráficos compuestos son pesados. Estas observaciones no justifican reemplazar la identidad.

La calidad del frontend no puede confirmarse visualmente en ejecución: `http://localhost/nakama/` respondió con conexión rechazada y no había un servidor local accesible. Las imágenes de `design/referencia-home.png` y `design/referencia-catalogo.png` se inspeccionaron como referencias estáticas; no se consideran capturas actuales de la aplicación.

## 2. Sistema de diseño actual

### Identidad y decisiones aparentemente intencionales

- Verde principal `#087a2f`, verde oscuro `#045923`, rojo `#f02128`, amarillo `#f4b400`, tinta oscura y superficies blancas/gris claro. Evidencia: `resources/css/store.css:44-53`.
- Roboto Condensed para la interfaz y Kalam para titulares de marca. La marca conserva el texto estilizado junto al recorte del logotipo. Evidencia: `resources/css/store.css:1, 59-62, 136-150, 249-260`; `resources/views/components/store/header.blade.php:8`.
- Barra utilitaria oscura, navegación verde, CTA rojos, promociones rojas, acentos amarillos y paneles de servicio verdes/negros. La repetición sostiene reconocimiento entre secciones. Evidencia: `resources/css/store.css:94-220, 270-285, 430-454, 490-503`.
- Ilustración compartida en forma de sprite recortado; componente de arte parametrizado por coordenadas. Evidencia: `resources/views/components/store/art.blade.php:1-2`; `resources/views/layouts/store.blade.php:45`.
- El diseño responde con cortes a 1199, 991, 767, 380 y 359 px; el catálogo y la ficha añaden sus propios ajustes. Evidencia: `resources/css/store.css:595-997, 1168-1173, 1229-1239`.

### Arquitectura observada

- Laravel 12 y Blade. Las vistas de tienda parten de `resources/views/layouts/store.blade.php`; hay layouts Breeze/Tailwind (`layouts/app.blade.php`), autenticación (`layouts/guest.blade.php`), Housekeeping (`housekeeping/layout.blade.php`) y cuenta bajo el layout de tienda (`account/layout.blade.php`).
- Vite define entradas por separado para `app.css/app.js`, `store.css/store.js`, `housekeeping.css` y `auth.css`. Evidencia: `vite.config.js`.
- Bootstrap se importa en `store.css` y aporta utilidades usadas en Blade. Tailwind está presente en `resources/css/app.css` y la configuración del proyecto; no es la base visible de la tienda.
- Alpine.js se inicializa desde las entradas de JS y gestiona menús, filtro móvil, controles de galería y personalización. Evidencia: `resources/js/app.js`, `resources/js/store.js`.
- Componentes reutilizables de tienda incluyen encabezado, pie, iconos SVG, ilustraciones, imágenes, precios, tarjetas, títulos y filtros bajo `resources/views/components/store/`.
- Tamaño observado: `store.css` 1.372 líneas/46.235 bytes; `housekeeping.css` 192 líneas/16.105 bytes; `auth.css` 69 líneas/7.327 bytes. CSS minificado de Bootstrap está bajo `resources/css/vendor/`.

## 3. Cobertura de dimensiones solicitadas

| Dimensión | Evaluación estática |
| --- | --- |
| Identidad visual | Clara y específica; preservar logotipo, verde dominante, wordmark y recursos ilustrados. La diferencia entre tienda, cuenta y Housekeeping requiere una decisión explícita, no uniformización automática. |
| Jerarquía tipográfica | Kalam identifica títulos y Roboto Condensed sostiene la interfaz. La caída del texto auxiliar a 6–8 px compromete lectura en móvil (IMP-001-TYPE-01). |
| Consistencia cromática | Sistema verde/rojo/amarillo reconocible, con tonos de apoyo divergentes entre layouts y algunos pares de contraste insuficientes (IMP-001-A11Y-02, IMP-001-SYS-02). |
| Espaciados y alineaciones | `.shop-container` limita contenido a 1320 px; las tarjetas usan rejillas y separaciones definidas. Los ajustes posteriores de proporción y el CSS acumulado dificultan saber qué reglas gobiernan el resultado. No se pudo juzgar alineación renderizada (IMP-001-SYS-01). |
| Iconografía | SVG propios y reutilizables, con algunos símbolos de fuente en navegación y SVG sociales inline (IMP-001-ICON-01). |
| Responsive | Hay reglas para móvil/tablet/escritorio, menú móvil, filtros superpuestos y rejillas adaptativas. No se verificó overflow, recorte ni alineación en los seis anchos solicitados; el filtro presenta un riesgo de foco (IMP-001-RESP-01). |
| Accesibilidad | Hay salto a contenido, foco visible, etiquetas y estados ARIA en varios controles; el nombre accesible de «Mi cuenta» no sobrevive a la ocultación visual del texto y hay contrastes por corregir (IMP-001-A11Y-01, IMP-001-A11Y-02). |
| Experiencia de usuario | La estructura cubre búsqueda, categorías, filtros, disponibilidad, precio, favoritos, carrito y avisos. No se pudo verificar contenido real, errores de formulario ni recorridos en vivo. |
| Estados interactivos | Se definen hover, focus-visible, selected/pressed y disabled en varios componentes. No se pudo comprobar su percepción con teclado, touch o cambios de estado reales. |
| Consistencia entre páginas | Store y cuenta comparten layout; autenticación y Housekeeping tienen entradas/hojas propias; `layouts/app` mantiene la plantilla Breeze. Confirmar rutas en uso antes de alinear (IMP-001-CONS-01). |
| Rendimiento visual | Imágenes de producto usan `loading="lazy"`; los sprites de más de 2 MB son fondos y las fuentes son remotas (IMP-001-LOAD-01, IMP-001-PERF-01). No se midieron tiempos. |
| Componentes/estilos duplicados | Componentes Blade de tienda reducen duplicación de markup; hojas y tokens separados, imports repetidos y overrides tardíos sugieren duplicación de estilos (IMP-001-SYS-01, IMP-001-SYS-02). |

## 4. Hallazgos y propuestas

Severidades: **Alta** = barrera importante de acceso/uso; **Media** = defecto visible o riesgo que conviene atender en una fase planificada; **Baja** = mejora de consistencia o eficiencia. La prioridad es orientativa y no equivale a una evaluación formal de conformidad.

### IMP-001-A11Y-01 — El enlace «Mi cuenta» queda sin nombre accesible en móvil

- **Severidad:** Alta.
- **Evidencia:** el enlace contiene el texto «Mi cuenta» en `resources/views/components/store/header.blade.php:12`; en `resources/css/store.css:720-779` se ocultan los `span` de las acciones del encabezado en móvil; el SVG comparte `aria-hidden="true"` en `resources/views/components/store/icon.blade.php:2`. Ese enlace no declara `aria-label`, a diferencia de favoritos y carrito en `header.blade.php:28-29`.
- **Impacto:** el control visual permanece, pero un lector de pantalla puede anunciarlo sin nombre.
- **Propuesta:** mantener un nombre accesible explícito en el enlace aunque el rótulo visual siga oculto. Revisar también el orden de foco del conjunto en el encabezado móvil.
- **Riesgo:** duplicar el nombre si se conserva texto accesible y se agrega un atributo redundante; validar una sola etiqueta efectiva.

### IMP-001-A11Y-02 — Contraste insuficiente en acentos amarillo/verde y rojo/blanco

- **Severidad:** Media.
- **Evidencia:** los valores de tienda están en `resources/css/store.css:44-53`; el estado activo de navegación usa amarillo sobre verde en torno a `:207-220`; las insignias de oferta usan blanco sobre rojo en `:373-380, 1088-1093`. Cálculo de contraste sRGB sobre los colores declarados: `#f4b400`/`#087a2f` = **2,97:1**; `#f02128`/`#fff` = **4,24:1**. Son combinaciones por debajo de 4,5:1 para texto de tamaño normal.
- **Impacto:** algunos textos activos y etiquetas pequeñas pueden ser difíciles de leer, especialmente con pantallas de baja calidad.
- **Propuesta:** ajustar únicamente las combinaciones de texto afectadas, preservando la paleta y su función. Validar todos los estados en fondos reales, incluyendo el gradiente existente de la barra.
- **Riesgo:** un cambio global de token alteraría CTA, etiquetas y estados que no comparten el mismo fondo; limitar la solución a pares de uso comprobados.

### IMP-001-TYPE-01 — Texto auxiliar cae a 6–8 px en anchos pequeños

- **Severidad:** Media.
- **Evidencia:** en `resources/css/store.css:875-895` se reduce el wordmark/caption para menos de 380 px y en `:989-992` a 6 px en el corte más estrecho. La auditoría solicitada incluye 360 px, donde el texto pequeño llega a 7 px.
- **Impacto:** el descriptor de marca en el encabezado pierde legibilidad y deja de ser útil como información.
- **Propuesta:** probar alternativas de composición para móvil que preserven logo y wordmark, y mantener el texto secundario en un tamaño legible o retirarlo visualmente sin afectar su nombre accesible.
- **Riesgo:** recuperar tamaño sin ajustar el ancho disponible puede provocar colisión con las acciones de cuenta/carrito.

### IMP-001-RESP-01 — Filtro móvil funciona como panel, pero no define una experiencia modal completa

- **Severidad:** Media.
- **Evidencia:** el filtro se vuelve un panel fijo a 767 px (`resources/css/store.css:1170-1173`); el `aside` recibe clase de apertura, pero no `role="dialog"`, `aria-modal`, ni un límite del foco (`resources/views/store/catalog.blade.php:13, 19-25`). Escape y el botón de cierre devuelven el foco; el clic del backdrop solo cierra el estado (`:21`).
- **Impacto:** al abrirlo, teclado y tecnologías de asistencia pueden seguir navegando elementos visualmente cubiertos; al cerrar tocando el backdrop el foco puede quedar en un nodo que ya no se ve.
- **Propuesta:** definir semántica y comportamiento de panel superpuesto, controlar foco/escape y devolverlo al disparador en todas las rutas de cierre.
- **Riesgo:** interacción con formularios y controles de filtro; preservar sus métodos, parámetros y valores existentes.

### IMP-001-LOAD-01 — Sprite gráfico de más de 2 MB se usa en el primer viewport

- **Severidad:** Media.
- **Evidencia:** `public/images/shop-reference.png` ocupa 2.235.971 bytes y `services-reference.png` 2.297.615 bytes. El primero es fondo CSS del `body` y del héroe en tienda (`resources/views/layouts/store.blade.php:45`, `resources/css/store.css:224-236`), así que no obtiene carga diferida propia de `<img>`. El componente de recorte fija dimensiones del sprite en `resources/views/components/store/art.blade.php:2`.
- **Impacto:** descarga y decodificación inicial notables, sobre todo en móvil; el recurso de fondo no se beneficia de `loading="lazy"`.
- **Propuesta:** medir peso decodificado y Largest Contentful Paint; optimizar formato/calidad o dividir solo los recursos que justifique la medición, conservando los recortes y la composición de marca.
- **Riesgo:** una recompresión o fragmentación puede producir artefactos, desalinear coordenadas de recorte o modificar la apariencia del logo; requiere comparación visual con la referencia original.

### IMP-001-SYS-01 — Reglas de tienda acumuladas en una hoja con overrides tardíos

- **Severidad:** Media.
- **Evidencia:** `resources/css/store.css` contiene 1.372 líneas. El bloque base responsive está en `:595-997`, luego hay ajustes de proporción y reglas repetidas (`:1036-1131`), catálogo/ficha (`:1133-1239`), cuenta/carrito/personalizados (`:1241-1346`) y un segundo ajuste del pie en `:1370-1372`.
- **Impacto:** cuesta ver qué regla es fuente de verdad y aumenta el riesgo de regresión al cambiar un breakpoint.
- **Propuesta:** en una fase autorizada, inventariar componentes y reglas efectivas, después consolidar duplicados por componente sin cambiar HTML ni comportamiento comercial.
- **Riesgo:** el orden de cascada forma parte del resultado actual; mover reglas puede cambiar la composición aunque los valores parezcan equivalentes.

### IMP-001-SYS-02 — Tokens de color y tipografía se repiten con nombres y valores cercanos

- **Severidad:** Baja.
- **Evidencia:** tienda, autenticación y administración declaran sus propias variables en `resources/css/store.css:44-53`, `resources/css/auth.css:3` y `resources/css/housekeeping.css:3`. Hay variaciones cercanas como `#087a2f`, `#087b39` en el correo (`resources/views/emails/transactional.blade.php:68,149,228`) y `#006b2e` en el `theme-color` de `resources/views/layouts/store.blade.php:42`. Roboto Condensed se importa tanto en `store.css:1` como en `housekeeping.css:1` y `auth.css:1`.
- **Impacto:** ajustes de marca requieren tocar varias superficies; cargas/definiciones redundantes son posibles dependiendo del empaquetado final.
- **Propuesta:** documentar primero tokens compartidos y excepciones justificadas; luego consolidar imports y referencias, comprobando todos los layouts.
- **Riesgo:** unificar tonos sin diferenciar contraste y función puede degradar estados existentes; verificar sobre cada fondo y no forzar tokens de marketing/correo.

### IMP-001-CONS-01 — El layout Breeze conserva otra capa visual y otro stack

- **Severidad:** Baja.
- **Evidencia:** `resources/views/layouts/app.blade.php:11-18` importa Figtree y el CSS/JS de app; usa clases Tailwind. La tienda usa Bootstrap, Roboto Condensed y Kalam (`resources/views/layouts/store.blade.php:36`, `resources/css/store.css:1-3`). Housekeeping tiene su propio CSS y navegación.
- **Impacto:** rutas que aún extiendan el layout Breeze pueden sentirse ajenas a la tienda; no se constató por navegación en vivo qué rutas están expuestas ni con qué frecuencia.
- **Propuesta:** inventariar rutas que usan cada layout y decidir de forma explícita si el panel interno debe mantener su estilo operativo separado o alinearse parcialmente con la marca.
- **Riesgo:** alinear estilos de autenticación o administración puede afectar legibilidad y orientación de trabajo; evitar uniformar por uniformar.

### IMP-001-ICON-01 — La iconografía mezcla pictogramas SVG y glifos de fuente

- **Severidad:** Baja.
- **Evidencia:** componente SVG central `resources/views/components/store/icon.blade.php:1-20`, pero la navegación usa `⌂` y `●` en `resources/views/components/store/header.blade.php:35,46`; otros iconos sociales se dibujan localmente en el pie.
- **Impacto:** diferencias de estilo, peso y alineación entre plataformas, y menor previsibilidad al cambiar de fuente/sistema.
- **Propuesta:** revisar los glifos de navegación contra el vocabulario SVG existente y conservar variaciones solo si son intencionales y consistentes con la referencia.
- **Riesgo:** sustituir símbolos puede cambiar el tono y la densidad del menú; no modificar el logo ni automatizar sustituciones globales.

### IMP-001-PERF-01 — Fuentes remotas condicionan el primer render

- **Severidad:** Baja.
- **Evidencia:** `resources/css/store.css:1`, `resources/css/auth.css:1` y `resources/css/housekeeping.css:1` usan `@import` de Google Fonts; el layout Breeze enlaza Bunny Fonts en `resources/views/layouts/app.blade.php:12-13`.
- **Impacto:** un proveedor lento o bloqueado puede retrasar la aplicación de fuentes y alterar saltos de línea durante la carga.
- **Propuesta:** medir carga real y CLS; si afecta, priorizar carga de fuentes con estrategia de precarga o fallback y revisar uso/licencia antes de alojarlas localmente.
- **Riesgo:** cambios de métrica tipográfica modifican alturas, anchos y cortes de texto; comparar antes y después en los breakpoints clave.

## 5. Aspectos sólidos observados

- El layout público declara español de Chile y viewport; la tienda añade enlace de salto a contenido y región principal (`resources/views/layouts/store.blade.php:2,6,46-48`).
- El CSS de tienda define foco visible y contempla movimiento reducido (`resources/css/store.css:71-72, 997-1002`); Housekeeping y autenticación también declaran foco visible en sus hojas propias.
- Las imágenes de productos incluyen `alt`, carga diferida y decodificación asíncrona por componente (`resources/views/components/store/image.blade.php`).
- Los enlaces de favoritos/carrito, búsqueda y botones de menú tienen nombres/estados accesibles en la plantilla; los controles de cantidad y galería cuentan con etiquetas en la ficha.
- Hay adaptaciones explícitas para escritorio, tablet y móvil en la home, el catálogo, las fichas y Housekeeping.
- El filtro móvil contempla cierre por Escape, cierre explícito y retorno de foco desde esos dos controles (`resources/views/store/catalog.blade.php:13,19,23`).
- Se conserva el mismo componente de tarjetas y precio en distintas vistas; las tablas administrativas y de pedidos tienen contenedores desplazables.

## 6. Criterios de aceptación propuestos

La auditoría no implementa estos cambios. Al autorizar fases futuras, aceptar cada una cuando:

1. Los enlaces y botones de navegación tengan nombre, estado y orden de teclado comprensibles con lector de pantalla en móvil y escritorio.
2. Los pares de texto/fondo alcancen contraste WCAG AA aplicable a su tamaño y peso; los estados hover/focus/activo también sean distinguibles.
3. El texto auxiliar conserve legibilidad a 360 y 390 px; no haya colisiones, scroll horizontal accidental ni controles recortados.
4. El filtro superpuesto mantenga el foco dentro mientras esté abierto, cierre por Escape, backdrop y control explícito, y devuelva el foco al disparador.
5. La marca y los recortes del arte comparen visualmente con los originales y no se altere el logo.
6. Cada vista y componente tenga una fuente de estilos identificable; consolidar reglas no cambie la cascada percibida.
7. Las rutas públicas, cuenta, autenticación y administración mantengan sus comportamientos actuales y no se alteren permisos ni lógica comercial.
8. Las medidas de peso de recursos, LCP y CLS se registren antes y después de cualquier optimización de activos/fuentes.

## 7. Plan de implementación por fases

1. **Base y medición:** confirmar rutas/layouts en uso, registrar capturas reales y baseline de carga; validar contraste en contextos reales.
2. **Accesibilidad y móvil:** corregir nombres accesibles y completar el ciclo de foco del filtro; ajustar escala y composición del encabezado en anchos estrechos.
3. **Sistema de estilos:** consolidar variables e imports solo después de inventariar excepciones; organizar CSS duplicado preservando cascada y componentes existentes.
4. **Rendimiento visual:** optimizar sprites y fuentes basándose en mediciones; comparar crops, arte, logo y estabilidad de carga.
5. **Verificación integral:** recorrer páginas públicas, cuenta, compra, autenticación y panel interno en dimensiones acordadas y con teclado/lector de pantalla. Validar comportamiento funcional sin modificar reglas comerciales.

## 8. Limitaciones de la auditoría

- La habilidad `$impeccable` no estaba disponible en el catálogo/herramientas de esta sesión; no se encontraron comandos `init`, `document`, `critique` ni `audit`. `.impeccable/config.local.json` solo contiene una preferencia de consentimiento. Por tanto, `PRODUCT.md` y `DESIGN.md` se redactaron mediante reconocimiento manual; no se afirma ejecución de las capacidades de Impeccable.
- El navegador local devolvió `ERR_CONNECTION_REFUSED` para `http://localhost/nakama/`; no se levantó servidor porque la petición limita los cambios a archivos de contexto e informe.
- No se inspeccionaron páginas renderizadas a 360, 390, 768, 1024, 1440 o 1920 px. Los breakpoints y riesgos responsive se infieren del CSS y Blade; el código no equivale a verificación visual en navegador.
- Las referencias PNG se usaron como referencias gráficas estáticas, no como evidencia de estado actual.
- No se ejecutó axe/Lighthouse, árbol de accesibilidad, pruebas con lectores de pantalla, medición de contraste en capturas, LCP, CLS ni análisis de red.
- No se auditaron lógica, base de datos, rutas de permisos, pagos, inventario ni funcionamiento comercial.
- Las severidades son una priorización de revisión visual estática; los hallazgos dinámicos deben confirmarse en ejecución antes de implementar.

