import { resolve } from 'node:path'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

// Kept apart from vite.config.ts because the Laravel plugin refuses to start in CI.
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': resolve(import.meta.dirname, 'resources/js'),
    },
  },
  test: {
    globals: true,
    environment: 'jsdom',
  },
})
