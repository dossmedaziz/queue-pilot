/// <reference types="vitest/config" />
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig, type Plugin } from 'vite'

const root = path.dirname(fileURLToPath(import.meta.url))
const hotFile = path.join(root, 'dist/hot')
const devPort = Number(process.env.QUEUE_PILOT_VITE_PORT ?? 5173)
const devOrigin = `http://localhost:${devPort}`

/**
 * Writes dist/hot while the dev server runs, so the Blade root view loads
 * assets from Vite (with HMR) instead of the published build.
 */
function queuePilotHotFile(): Plugin {
  return {
    name: 'queue-pilot-hot-file',
    apply: 'serve',
    configureServer(server) {
      server.httpServer?.once('listening', () => {
        fs.mkdirSync(path.dirname(hotFile), { recursive: true })
        fs.writeFileSync(hotFile, devOrigin)
      })

      const clean = () => {
        if (fs.existsSync(hotFile)) fs.rmSync(hotFile)
      }

      process.on('exit', clean)
      process.on('SIGINT', () => process.exit())
      process.on('SIGTERM', () => process.exit())
      process.on('SIGHUP', () => process.exit())
    },
  }
}

export default defineConfig({
  // Relative base: the bundle works from public/vendor/queue-pilot under
  // any ASSET_URL or sub-directory install.
  base: './',
  plugins: [react(), tailwindcss(), queuePilotHotFile()],
  resolve: {
    alias: { '@': path.join(root, 'resources/js') },
  },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    manifest: 'manifest.json',
    assetsDir: 'assets',
    sourcemap: false,
    chunkSizeWarningLimit: 700,
    rolldownOptions: {
      input: path.join(root, 'resources/js/app.tsx'),
    },
  },
  server: {
    port: devPort,
    strictPort: true,
    origin: devOrigin,
    cors: true,
  },
  test: {
    environment: 'jsdom',
    include: ['resources/js/**/*.test.{ts,tsx}'],
    setupFiles: ['resources/js/test/setup.ts'],
    css: false,
  },
})
