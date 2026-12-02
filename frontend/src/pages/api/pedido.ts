import type { APIRoute } from 'astro';
import { createOrder, getProductsByIds, type OrderInput } from '../../lib/woo';

const json = (data: unknown, status = 200) =>
  new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });

const str = (v: unknown, max: number) => (typeof v === 'string' ? v.trim().slice(0, max) : '');

/**
 * Recibe el carrito y los datos del cliente y crea el pedido en WooCommerce.
 * El cliente solo envía IDs y cantidades: los precios los pone WooCommerce.
 */
export const POST: APIRoute = async ({ request }) => {
  let body: Record<string, unknown>;
  try {
    body = await request.json();
  } catch {
    return json({ error: 'Solicitud inválida.' }, 400);
  }

  const nombre = str(body.nombre, 80);
  const telefono = str(body.telefono, 20);
  const email = str(body.email, 120);
  const entrega = body.entrega === 'recojo' ? 'recojo' : 'delivery';
  const direccion = str(body.direccion, 200);
  const distrito = str(body.distrito, 60);
  const notas = str(body.notas, 500);

  const errors: Record<string, string> = {};
  if (nombre.length < 2) errors.nombre = 'Escribe tu nombre.';
  if (!/^[0-9+\s-]{6,20}$/.test(telefono)) errors.telefono = 'Escribe un teléfono válido (ej. 987 654 321).';
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = 'El correo no es válido.';
  if (entrega === 'delivery' && direccion.length < 5) errors.direccion = 'Escribe la dirección de entrega.';

  const rawItems = Array.isArray(body.items) ? body.items.slice(0, 60) : [];
  const items = rawItems
    .map((i: { productId?: unknown; quantity?: unknown }) => ({
      productId: Number(i?.productId),
      quantity: Math.floor(Number(i?.quantity)),
    }))
    .filter((i) => Number.isInteger(i.productId) && i.productId > 0 && i.quantity >= 1 && i.quantity <= 99);
  if (!items.length) errors.items = 'Tu carrito está vacío.';

  if (Object.keys(errors).length) return json({ error: 'Revisa los datos del formulario.', fields: errors }, 422);

  try {
    // Comprobar que los productos existen y tienen stock antes de crear el pedido.
    const products = await getProductsByIds(items.map((i) => i.productId));
    const unavailable = items.filter((i) => {
      const p = products.find((x) => x.id === i.productId);
      return !p || !p.inStock || i.quantity > p.maxQty;
    });
    if (unavailable.length) {
      const names = unavailable.map((i) => products.find((x) => x.id === i.productId)?.name ?? `#${i.productId}`);
      return json({ error: `Sin stock suficiente: ${names.join(', ')}. Ajusta tu carrito.`, unavailable: unavailable.map((i) => i.productId) }, 409);
    }

    const input: OrderInput = { nombre, telefono, email, entrega, direccion, distrito, notas, items };
    const order = await createOrder(input);
    return json({ id: order.id, number: order.number, key: order.order_key, total: order.total });
  } catch (e) {
    console.error('[pedido]', e);
    return json({ error: 'No pudimos registrar tu pedido. Inténtalo de nuevo o llámanos.' }, 502);
  }
};
