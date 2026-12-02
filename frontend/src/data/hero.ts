/**
 * Configuración de la portada "scroll-world" (motor: public/scroll-world/scrub-engine.js).
 *
 * Por ahora cada escena usa solo una imagen (`still`): el motor hace zoom suave
 * y funde una escena con la siguiente al hacer scroll.
 *
 * Cuando se generen los vídeos con la skill /scroll-world (Higgsfield/Monid),
 * basta con añadir `clip` (y `clipMobile`) a cada sección y la lista
 * `connectors` con los vídeos de transición. No hace falta tocar nada más.
 */
export const heroConfig = {
  hint: 'desliza para entrar',
  diveScroll: 1.1,
  connScroll: 0.9,
  nav: false,
  atmosphere: true,
  sections: [
    {
      id: 'bienvenida',
      label: 'Bienvenida',
      still: '/scroll-world/01-fachada.svg',
      accent: '#1f6b3a',
      eyebrow: 'Tu minimarket de barrio',
      title: 'Todo lo de la casa, a la vuelta de la esquina',
      body: 'Abarrotes, lácteos, bebidas y artículos de limpieza a precio justo. Pide por la web y págalo al recibir.',
      tags: ['Delivery en el barrio', 'Recojo en tienda'],
    },
    {
      id: 'abarrotes',
      label: 'Abarrotes',
      still: '/scroll-world/02-abarrotes.svg',
      accent: '#c9772b',
      eyebrow: 'Despensa completa',
      title: 'Arroz, aceite, fideos y conservas',
      body: 'Las marcas de siempre para el menú de cada día, con stock actualizado.',
      tags: ['Arroz', 'Aceite', 'Fideos', 'Atún'],
    },
    {
      id: 'frescos',
      label: 'Lácteos y bebidas',
      still: '/scroll-world/03-frescos.svg',
      accent: '#3b7dd8',
      eyebrow: 'Del refri a tu mesa',
      title: 'Leche, huevos, pan y bebidas heladas',
      body: 'Lo que necesitas para el desayuno y el lonche, listo para llevar.',
      tags: ['Lácteos', 'Huevos', 'Panadería', 'Bebidas'],
    },
    {
      id: 'pedido',
      label: 'Haz tu pedido',
      still: '/scroll-world/04-pedido.svg',
      accent: '#e0a514',
      eyebrow: 'Pedido en 3 pasos',
      title: 'Elige, pide y paga al recibir',
      body: 'Agrega tus productos al carrito, deja tus datos y te llamamos para confirmar. Efectivo, Yape o Plin.',
      cta: {
        primary: { label: 'Ver productos', href: '/productos' },
        secondary: { label: 'Ofertas de hoy', href: '#destacados' },
      },
    },
  ],
  connectors: [] as (string | null)[],
};
