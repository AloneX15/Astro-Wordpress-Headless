/**
 * Carrito en el navegador (nanostores + localStorage).
 * Los precios guardados aquí son solo para mostrar: el servidor
 * recalcula todo con los precios reales de WooCommerce al hacer el pedido.
 */
import { map, computed } from 'nanostores';

export interface CartItem {
  id: number;
  slug: string;
  name: string;
  price: number;
  image: string | null;
  qty: number;
  max: number;
}

const KEY = 'minimarket-carrito-v1';

function load(): Record<string, CartItem> {
  try {
    const raw = typeof localStorage !== 'undefined' ? localStorage.getItem(KEY) : null;
    return raw ? JSON.parse(raw) : {};
  } catch {
    return {};
  }
}

export const cart = map<Record<string, CartItem>>({});

if (typeof window !== 'undefined') {
  cart.set(load());
  cart.listen((value) => {
    try {
      localStorage.setItem(KEY, JSON.stringify(value));
    } catch {
      /* modo privado o almacenamiento bloqueado: el carrito vive solo en esta pestaña */
    }
  });
  // Mantener sincronizadas varias pestañas abiertas.
  window.addEventListener('storage', (e) => {
    if (e.key === KEY) cart.set(load());
  });
}

export const cartCount = computed(cart, (c) => Object.values(c).reduce((n, i) => n + i.qty, 0));
export const cartTotal = computed(cart, (c) => Object.values(c).reduce((n, i) => n + i.qty * i.price, 0));

export function addToCart(item: Omit<CartItem, 'qty'>, qty = 1) {
  const current = cart.get()[item.id];
  const next = Math.min((current?.qty ?? 0) + qty, item.max || 99);
  cart.setKey(String(item.id), { ...item, qty: next });
}

export function setQty(id: number, qty: number) {
  const current = cart.get()[id];
  if (!current) return;
  if (qty <= 0) return removeFromCart(id);
  cart.setKey(String(id), { ...current, qty: Math.min(qty, current.max || 99) });
}

export function removeFromCart(id: number) {
  const { [String(id)]: _removed, ...rest } = cart.get();
  cart.set(rest);
}

export function clearCart() {
  cart.set({});
}
