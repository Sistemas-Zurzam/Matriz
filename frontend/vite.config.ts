import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { componentTagger } from 'lovable-tagger'
import path from 'node:path'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => ({
  server: {
    host: '::',
    port: 8080,
    proxy: {
      '/api': { target: 'http://127.0.0.1:8000', changeOrigin: true },
    },
  },
  plugins: [react(), tailwindcss(), mode === 'development' && componentTagger()].filter(Boolean),
  resolve: {
    alias: { '@': path.resolve(import.meta.dirname, './src') },
  },
}))
