# Minimarket Don Lucho — Astro + WordPress headless

Tienda online para un minimarket (Perú, soles):

- **WordPress + WooCommerce** (`http://localhost:8080/wp-admin`): la tienda gestiona aquí productos, precios, stock y pedidos, sin programar.
- **Astro** (`http://localhost:4321`): la web que ven los clientes. Incluye catálogo, buscador, carrito y pedido con pago contra entrega o recojo en tienda.
- **Portada scroll-world**: un recorrido animado al hacer scroll, hecho con el motor de [oso95/scroll-world](https://github.com/oso95/scroll-world) (MIT).

```
docker compose ── db (MariaDB) ─ wordpress :8080 (WooCommerce + mu-plugin headless)
frontend/      ── Astro SSR :4321 ──► lee la Store API pública
                                 └─► crea pedidos con la REST v3 (claves solo en el servidor)
```

## Puesta en marcha

Necesitas Docker Desktop y Node 20 o superior.

```bash
cp .env.example .env                       # opcional: cambia las contraseñas
docker compose up -d                       # WordPress + base de datos
docker compose run --rm wpcli bash /scripts/bootstrap.sh
cd frontend && npm install && npm run dev  # http://localhost:4321
```

`bootstrap.sh` se puede ejecutar varias veces sin duplicar nada. Hace lo siguiente:

- Instala WordPress en español y WooCommerce, con moneda PEN y país Perú.
- Activa el pago contra entrega.
- Crea 5 categorías y 10 productos de muestra.
- Crea el usuario de la tienda.
- Genera `frontend/.env` con las claves de la API.

| Usuario | Contraseña | Para qué |
|---|---|---|
| `tienda` | `tienda123` | Personal de la tienda: productos y pedidos (rol *Gestor de tienda*) |
| `admin` | `admin123` | Administrador técnico |

Para producción: `npm run build && npm start` en `frontend/`. Sirve WordPress con HTTPS y ajusta `WP_URL` y `FRONTEND_URL`.

## Guía para la tienda (sin programar)

Entra en **http://localhost:8080/wp-admin** con el usuario `tienda`. El Escritorio muestra una guía rápida.

**Subir un producto nuevo**
1. Pulsa **＋ Nuevo producto**, en la barra superior o en el Escritorio.
2. Escribe el **nombre**.
3. En **Datos del producto**, pon el **Precio normal (S/)**. Para una oferta, usa **Precio rebajado**.
4. En la pestaña **Inventario**, marca **Gestionar inventario** y escribe la cantidad en stock.
5. A la derecha, sube la **Imagen del producto** y marca su **categoría**.
6. Pulsa **Publicar**. El producto aparece en la web al instante.

**Cambiar un precio o el stock**: ve a *Productos*, abre el producto, cambia el dato y pulsa **Actualizar**.

**Destacar un producto en la portada**: en la lista de *Productos*, pulsa la ⭐ del producto.

**Pedidos**: entra en *WooCommerce → Pedidos*.
- Los pedidos nuevos llegan como **Procesando** y traen el nombre, el teléfono, la dirección o "Recojo en tienda", y las notas del cliente.
- Llama al cliente para confirmar.
- Cuando lo entregues, cambia el estado a **Completado**.
- El stock se descuenta solo.

## Productos de muestra

Son precios de referencia de supermercados de Lima, tomados en diciembre de 2026. La tienda debe ajustarlos a sus precios reales.

| SKU | Producto | Categoría | Precio |
|---|---|---|---|
| MM-001 | Arroz Costeño Extra 5 kg | Abarrotes | S/ 22.90 ✔ |
| MM-002 | Aceite vegetal Primor Clásico 900 ml | Abarrotes | S/ 10.30 ✔ |
| MM-003 | Azúcar rubia Cartavio 1 kg | Abarrotes | S/ 4.50 |
| MM-004 | Fideo spaghetti Don Vittorio 450 g | Abarrotes | S/ 3.80 |
| MM-005 | Atún Florida en trozos 140 g | Abarrotes | S/ 6.50 |
| MM-006 | Leche Gloria entera lata 390 g | Lácteos y huevos | S/ 4.50 ✔ |
| MM-007 | Huevos pardos La Calera x15 | Lácteos y huevos | S/ 13.90 |
| MM-008 | Gaseosa Inca Kola 1.5 L | Bebidas | S/ 7.00 |
| MM-009 | Pan de molde blanco Bimbo 600 g | Panadería | S/ 9.90 |
| MM-010 | Papel higiénico Elite doble hoja x4 | Limpieza y hogar | S/ 6.90 |

✔ = precio contrastado con una fuente online (Tottus/Falabella, Metro vía Knasta, Plaza Vea). El resto son estimaciones.

Las imágenes son de muestra: un círculo con iniciales, generado en la instalación. Reemplázalas por fotos reales desde el panel.

## Portada scroll-world

- Motor: `frontend/public/scroll-world/scrub-engine.js`, una copia sin modificar del repositorio, con licencia MIT.
- Escenas y textos: `frontend/src/data/hero.ts`.
- Por ahora cada escena es una ilustración SVG (`public/scroll-world/*.svg`). El motor hace zoom y funde una escena con la siguiente.

Para el vuelo de cámara con vídeo hecho con IA, la skill ya está instalada en `~/.claude/skills/scroll-world`. Requiere cuentas de pago en Higgsfield y Monid, más ffmpeg. Los pasos son:
1. Ejecuta `/scroll-world` en Claude Code. Te preguntará el estilo y el presupuesto antes de generar nada.
2. Copia los `.mp4` a `frontend/public/scroll-world/`.
3. Añade `clip` a cada sección y la lista `connectors` en `hero.ts`.

## Estructura

```
docker-compose.yml
scripts/bootstrap.sh     instalación de WordPress/WooCommerce
scripts/seed.php         categorías, productos, usuario tienda, claves API
wordpress/mu-plugins/    CORS, redirección a Astro, panel simplificado, guía en el Escritorio
frontend/src/lib/woo.ts  cliente WooCommerce (Store API + REST v3 con OAuth1/Basic)
frontend/src/stores/     carrito (nanostores + localStorage)
frontend/src/pages/      inicio, /productos, /producto/[slug], /carrito, /pedido/[id], /api/pedido
```

## Seguridad

- Las claves de WooCommerce solo están en `frontend/.env`, en el servidor. Ese archivo no se sube a git.
- El cliente envía solo IDs y cantidades. WooCommerce calcula los precios y el endpoint comprueba el stock antes de crear el pedido.
- La página de confirmación exige la clave del pedido, así que nadie puede ver pedidos ajenos cambiando el número.
