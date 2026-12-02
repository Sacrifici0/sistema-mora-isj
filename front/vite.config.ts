/// <reference types="vitest/config" />
import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  // Producción se publica bajo un prefijo (VITE_BASE); desarrollo, en la raíz.
  base: process.env.VITE_BASE ?? '/',
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': path.resolve(__dirname, './src') },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    // Los bind mounts de Docker Desktop en Windows no siempre notifican cambios.
    // En Linux se puede desactivar con VITE_USE_POLLING=false.
    watch: {
      usePolling: process.env.VITE_USE_POLLING !== 'false',
      interval: 300,
    },
    // El navegador llega al HMR a traves de Nginx (puerto 8080), no al contenedor.
    hmr: { clientPort: 8080 },
  },
  // Solo componentes: las pruebas de tests/*.test.ts siguen con node --test.
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.tsx'],
    setupFiles: ['src/test/setup.ts'],
  },
})
