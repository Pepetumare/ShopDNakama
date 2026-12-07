# Shop D. Nakama — Contexto de diseño

## Dirección visual existente

La interfaz usa una identidad de tienda geek con verde como color principal, rojo para promociones y acciones destacadas, amarillo para acentos, negro para barras de utilidad y pie de página, y fondos blancos o gris claro. El logotipo circular y el wordmark «SHOP D. NAKAMA» son elementos de marca existentes. La ilustración compuesta en `public/images/shop-reference.png` alimenta recortes de marca, héroe, categorías y paneles; `design/referencia-home.png` y `design/referencia-catalogo.png` documentan referencias visuales, no capturas verificadas del estado desplegado.

La dirección tipográfica combina Roboto Condensed para lectura y controles con Kalam para titulares y acentos expresivos. Las formas redondeadas, pictogramas de trazo, nombres de categorías y guiños de cultura japonesa hacen reconocible la tienda. El área interna conserva verdes oscuros y una estructura de navegación propia; autenticación usa un lienzo independiente, pero mantiene logotipo, tipografía y verdes.

## Tokens observados

Los valores describen CSS actual; no son una propuesta de sustitución.

| Uso | Valor o familia observada |
| --- | --- |
| Verde tienda | `--green: #087a2f` |
| Verde oscuro tienda | `--dark-green: #045923` |
| Tinta | `--ink: #111` |
| Rojo de acento | `--red: #f02128` |
| Amarillo de acento | `--yellow: #f4b400` |
| Fondo suave / línea | `#f5f5f5` / `#e4e4e4` |
| Tipografía de interfaz | Roboto Condensed, con Arial como alternativa |
| Tipografía expresiva | Kalam (peso 700), con cursiva como alternativa |
| Ancho principal | `.shop-container` hasta 1320 px |
| Base de componentes | Bootstrap CSS junto con clases propias |

Housekeeping define otra escala nominal (`--hk-dark`, `--hk-muted`, etc.); autenticación usa `--auth-*`. Hay equivalencias parciales pero no un contrato de tokens único entre entradas.

## Patrones de layout y componentes

- Tienda: barra de promesas, marca y búsqueda, acciones de cuenta/favoritos/carrito y navegación principal; contenido, pie y acceso flotante a WhatsApp.
- Home: héroe, categorías, productos destacados, servicios personalizados, beneficios y contenido comunitario.
- Catálogo: introducción visual, categorías rápidas, filtros, orden, rejilla de productos y paginación.
- Ficha de producto: galería, precio/disponibilidad, cantidad y acciones, información y productos relacionados.
- Cuenta: navegación lateral que pasa a una lista horizontal en pantallas pequeñas.
- Autenticación: pantalla independiente centrada en una tarjeta.
- Housekeeping: barra lateral en escritorio y menú superpuesto en móvil, paneles, formularios y tablas.
- Componentes Blade reutilizables observados: encabezado, pie, icono, recorte artístico, imagen, precio, tarjetas, categorías, beneficios y filtros.

## Criterios de preservación

Conservar la paleta característica, el logotipo, las referencias visuales japonesas y la voz cercana. Las mejoras futuras deben favorecer jerarquía, legibilidad, consistencia, accesibilidad y carga sin borrar esos rasgos. No introducir gradientes o adornos nuevos por defecto; valorar los tratamientos que ya existen en su contexto antes de recomendar cambios.

