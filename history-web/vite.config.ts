import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { fileURLToPath, URL } from 'node:url'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: '127.0.0.1',
    port: 5173,
    proxy: {
      // 将 /api 请求代理到 Laravel 后端
      '/api': {
        target: 'http://127.0.0.1:80',
        changeOrigin: true,
      },
      // 将 /admin-api 请求代理到 Laravel 后端
      '/admin-api': {
        target: 'http://127.0.0.1:80',
        changeOrigin: true,
      },
      // 将 storage 静态资源请求代理到后端
      '/storage': {
        target: 'http://127.0.0.1:80',
        changeOrigin: true,
      },
    },
  },
})
