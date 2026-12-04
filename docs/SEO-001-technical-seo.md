# SEO-001: política SEO técnico

- Inicio: título y descripción de marca en español de Chile; canonical al inicio.
- Catálogo sin filtros: indexable y canonical `/catalogo`.
- Búsqueda, categoría, precio, disponibilidad u orden: `noindex,follow`, canonical `/catalogo`.
- Catálogo paginado: `noindex,follow`; la página 2 o posterior conserva canonical HTTPS a esa misma página y sus parámetros. No se canoniza a la página 1.
- Productos: solo la consulta pública de productos activos y visibles devuelve 200. Su título, descripción y Open Graph se generan con datos reales. Variantes de colecciones publicadas que redirigen a la colección no aparecen como URL separada en el sitemap.
- Colecciones: usan `seo_title` y `seo_description` cuando existen; `?tomo=N` mantiene canonical a la colección, sin parámetro de selección.
- Carrito, checkout, resultados de pago, personalización, autenticación y cuenta: `noindex,follow`. Housekeeping mantiene su propio `noindex,nofollow` y sus rutas autenticadas.
- `/sitemap.xml` enumera inicio, catálogo, productos públicos con URL propia y colecciones publicadas con tomos visibles. No incluye `lastmod`, porque los timestamps disponibles no distinguen cambios editoriales de inventario y actividad operativa.
- `robots.txt` permite rastreo y declara el sitemap; las páginas no indexables usan la meta robots para que el buscador pueda leer esa instrucción.
