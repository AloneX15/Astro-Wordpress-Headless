/**
 * Acceso a WooCommerce (WordPress headless).
 * - Lectura del catálogo: Store API pública (sin claves).
 * - Creación de pedidos: REST API v3 con claves. SOLO se usa en el servidor.
 */
import { createHmac, randomBytes } from 'node:crypto';

function env(key: string): string | undefined {
  return process.env[key] ?? (import.meta.env[key] as string | undefined);
}

export const WP_URL = (env('WP_URL') ?? 'http://localhost:8080').replace(/\/$/, '');

/* ------------------------------------------------------------------ */
/* Tipos                                                               */
/* ------------------------------------------------------------------ */
interface StorePrices {
  price: string;
  regular_price: string;
  sale_price: string;
  currency_minor_unit: number;
  currency_code: string;
}

interface StoreProduct {
  id: number;
  name: string;
  slug: string;
  sku: string;
  short_description: string;
  description: string;
  on_sale: boolean;
  prices: StorePrices;
  images: { id: number; src: string; thumbnail: string; alt: string }[];
  categories: { id: number; name: string; slug: string }[];
  is_in_stock: boolean;
  is_purchasable: boolean;
  add_to_cart: { maximum: number };
}

export interface Product {
  id: number;
  name: string;
  slug: string;
  sku: string;
  shortDescription: string;
  description: string;
  price: number;
  regularPrice: number;
  onSale: boolean;
  image: string | null;
  thumbnail: string | null;
  imageAlt: string;
  categories: { name: string; slug: string }[];
  inStock: boolean;
  maxQty: number;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  count: number;
}

/* ------------------------------------------------------------------ */
/* Lectura del catálogo (Store API)                                    */
/* ------------------------------------------------------------------ */
async function storeGet<T>(path: string, params: Record<string, string | number | undefined> = {}): Promise<T> {
  const url = new URL(`${WP_URL}/wp-json/wc/store/v1/${path}`);
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== '') url.searchParams.set(k, String(v));
  const res = await fetch(url, { headers: { Accept: 'application/json' } });
  if (!res.ok) throw new Error(`WooCommerce respondió ${res.status} en ${path}`);
  return res.json() as Promise<T>;
}

const toNumber = (minor: string, unit: number) => Number(minor) / 10 ** unit;

function stripHtml(html: string): string {
  return html.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
}

function mapProduct(p: StoreProduct): Product {
  const u = p.prices.currency_minor_unit;
  const img = p.images[0];
  return {
    id: p.id,
    name: decodeEntities(p.name),
    slug: p.slug,
    sku: p.sku,
    shortDescription: stripHtml(decodeEntities(p.short_description)),
    description: p.description,
    price: toNumber(p.prices.price, u),
    regularPrice: toNumber(p.prices.regular_price, u),
    onSale: p.on_sale,
    image: img?.src ?? null,
    thumbnail: img?.thumbnail ?? img?.src ?? null,
    imageAlt: img?.alt || decodeEntities(p.name),
    categories: p.categories.map((c) => ({ name: decodeEntities(c.name), slug: c.slug })),
    inStock: p.is_in_stock && p.is_purchasable,
    maxQty: p.add_to_cart?.maximum ?? 99,
  };
}

function decodeEntities(s: string): string {
  return s
    .replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n)))
    .replace(/&amp;/g, '&')
    .replace(/&quot;/g, '"')
    .replace(/&#039;|&apos;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>');
}

export async function getProducts(opts: { category?: string; search?: string; featured?: boolean; perPage?: number } = {}): Promise<Product[]> {
  const list = await storeGet<StoreProduct[]>('products', {
    per_page: opts.perPage ?? 100,
    category: opts.category,
    search: opts.search,
    featured: opts.featured ? 'true' : undefined,
    orderby: 'title',
    order: 'asc',
  });
  return list.map(mapProduct);
}

export async function getProduct(slug: string): Promise<Product | null> {
  const list = await storeGet<StoreProduct[]>('products', { slug });
  return list[0] ? mapProduct(list[0]) : null;
}

export async function getProductsByIds(ids: number[]): Promise<Product[]> {
  if (!ids.length) return [];
  const list = await storeGet<StoreProduct[]>('products', { include: ids.join(','), per_page: 100 });
  return list.map(mapProduct);
}

export async function getCategories(): Promise<Category[]> {
  const list = await storeGet<Category[]>('products/categories');
  return list
    .filter((c) => c.count > 0 && c.slug !== 'uncategorized' && c.slug !== 'sin-categorizar')
    .map((c) => ({ id: c.id, name: decodeEntities(c.name), slug: c.slug, count: c.count }));
}

/* ------------------------------------------------------------------ */
/* Pedidos (REST v3, solo servidor)                                    */
/* ------------------------------------------------------------------ */
const rfc3986 = (s: string) =>
  encodeURIComponent(s).replace(/[!'()*]/g, (c) => '%' + c.charCodeAt(0).toString(16).toUpperCase());

/** Firma OAuth 1.0a (la que WooCommerce exige cuando WordPress no usa HTTPS). */
function oauthUrl(method: string, url: string, key: string, secret: string): string {
  const params: Record<string, string> = {
    oauth_consumer_key: key,
    oauth_nonce: randomBytes(16).toString('hex'),
    oauth_signature_method: 'HMAC-SHA256',
    oauth_timestamp: String(Math.floor(Date.now() / 1000)),
  };
  const norm = Object.keys(params)
    .sort()
    .map((k) => `${rfc3986(k)}=${rfc3986(params[k])}`)
    .join('&');
  const base = [method.toUpperCase(), rfc3986(url), rfc3986(norm)].join('&');
  params.oauth_signature = createHmac('sha256', `${secret}&`).update(base).digest('base64');
  const u = new URL(url);
  for (const [k, v] of Object.entries(params)) u.searchParams.set(k, v);
  return u.toString();
}

async function adminRequest<T>(method: 'GET' | 'POST', path: string, body?: unknown): Promise<T> {
  const key = env('WC_CONSUMER_KEY');
  const secret = env('WC_CONSUMER_SECRET');
  if (!key || !secret) throw new Error('Faltan WC_CONSUMER_KEY / WC_CONSUMER_SECRET en frontend/.env');

  const base = `${WP_URL}/wp-json/wc/v3/${path}`;
  const headers: Record<string, string> = { 'Content-Type': 'application/json', Accept: 'application/json' };
  let url = base;
  if (base.startsWith('https://')) {
    headers.Authorization = 'Basic ' + Buffer.from(`${key}:${secret}`).toString('base64');
  } else {
    url = oauthUrl(method, base, key, secret);
  }
  const res = await fetch(url, { method, headers, body: body ? JSON.stringify(body) : undefined });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error((data as { message?: string }).message ?? `Error ${res.status} al llamar a ${path}`);
  return data as T;
}

export interface OrderInput {
  nombre: string;
  telefono: string;
  email?: string;
  entrega: 'delivery' | 'recojo';
  direccion?: string;
  distrito?: string;
  notas?: string;
  items: { productId: number; quantity: number }[];
}

export interface CreatedOrder {
  id: number;
  number: string;
  order_key: string;
  total: string;
  status: string;
}

export async function createOrder(input: OrderInput): Promise<CreatedOrder> {
  const [first, ...rest] = input.nombre.trim().split(/\s+/);
  const address = {
    first_name: first,
    last_name: rest.join(' '),
    phone: input.telefono,
    email: input.email || undefined,
    address_1: input.entrega === 'delivery' ? input.direccion ?? '' : 'Recojo en tienda',
    city: input.distrito || 'Lima',
    state: 'LIM',
    country: 'PE',
  };
  return adminRequest<CreatedOrder>('POST', 'orders', {
    payment_method: 'cod',
    payment_method_title: 'Pago contra entrega / recojo en tienda',
    set_paid: false,
    status: 'processing',
    created_via: 'tienda-web',
    customer_note: input.notas ?? '',
    billing: address,
    shipping: { ...address, email: undefined, phone: input.telefono },
    line_items: input.items.map((i) => ({ product_id: i.productId, quantity: i.quantity })),
    meta_data: [{ key: '_mm_entrega', value: input.entrega }],
  });
}

export async function getOrder(id: number): Promise<CreatedOrder & {
  line_items: { name: string; quantity: number; total: string }[];
  billing: { first_name: string; phone: string; address_1: string };
  meta_data: { key: string; value: unknown }[];
}> {
  return adminRequest('GET', `orders/${id}`);
}
