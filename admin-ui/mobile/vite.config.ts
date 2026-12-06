import { fileURLToPath, URL } from 'node:url'
import uniModule from '@dcloudio/vite-plugin-uni'
import { defineConfig, loadEnv } from 'vite'

const uni = (uniModule as unknown as { default: typeof uniModule }).default || uniModule

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd())
  return {
    plugins: [uni()],
    resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
    css: { preprocessorOptions: { scss: { api: 'modern-compiler', silenceDeprecations: ['legacy-js-api'] } } },
    server: {
      host: '127.0.0.1',
      port: 9000,
      strictPort: true,
      proxy: {
        '/api': {
          target: env.VITE_DEV_PROXY_TARGET || 'http://127.0.0.1:8000',
          changeOrigin: true,
        },
      },
    },
    build: { sourcemap: false },
  }
})
