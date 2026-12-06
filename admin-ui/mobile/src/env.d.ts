/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_APP_TITLE?: string
  readonly VITE_WX_APPID?: string
  readonly VITE_WECHAT_MP_APPID?: string
  readonly VITE_API_ORIGIN?: string
  readonly VITE_API_BASE_URL?: string
  readonly VITE_UPLOAD_URL?: string
  readonly VITE_DEV_PROXY_TARGET?: string
}

declare module '*.uvue' {
  import type { DefineComponent } from 'vue'
  const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown>
  export default component
}
