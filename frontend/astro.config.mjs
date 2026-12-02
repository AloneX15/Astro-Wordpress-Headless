// @ts-check
import { defineConfig } from 'astro/config';
import node from '@astrojs/node';

// SSR: cada visita lee los productos actuales de WordPress, así lo que la
// tienda publique en el panel aparece al instante, sin volver a compilar.
export default defineConfig({
  output: 'server',
  adapter: node({ mode: 'standalone' }),
  server: { port: 4321, host: true },
});
