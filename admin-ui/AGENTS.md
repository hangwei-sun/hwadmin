# HwAdmin 管理端前端规范 (admin-ui/)

> **上级指南**：[`../AGENTS.md`](../AGENTS.md)。`admin-ui/` 是唯一管理端源码（Vue 3 + Vite + TS + Pinia + Element Plus），禁止提交 `Vite-vue/` 等重复目录。

## 一、前端安全边界

| 级别 | 路径 | 说明 |
| :--- | :--- | :--- |
| 🟢 **放心改** | `server/public/plugins/{name}/admin.html`<br>`src/views/{biz}/` + `src/api/{biz}.ts` | 最推荐独立插件免编译 `admin.html`；在 `admin-ui` 内开发请把页面和接口放在 `src/views/{biz}/` 和 `src/api/{biz}.ts`。 |
| 🔴 **别改** | `src/layout/`、`src/router/`、`src/store/`、`src/directives/`、`src/views/system/plugin/`、`FrameworkUpdateDialog.vue` | 框架核心底座，修改会破坏动态路由、鉴权与在线更新。 |
| ⚠️ **构建保护** | `server/public/admin/hwadmin-official-ui.json` | 改完前端跑 `pnpm build:sync` 会自动写入二开保护标记，在线更新时会自动跳过 `public/admin/`；**别删这个文件**。 |

## 二、前端开发 5 条铁律

1. **动态路由**：后端 `auth_rule.component`（如 `@/views/biz/order/index.vue`）会自动映射到 `src/views/` 对应文件，新建页面只需在对应目录创建 `index.vue`。
2. **表格与 Hook**：列表页优先用 `<HwTable<T>>` + `useCrudTable<T, Q>`；删除接口签名必须为 `(ids: (string | number)[]) => Promise<any>`。
3. **组件与时间戳踩坑**：`<el-radio>` / `<el-radio-button>` 一律用 `:value`（别用已废弃的 `label`）；格式化秒级时间戳先转数值判零：`const n = Number(ts || 0); if (!n || n <= 0) return '-'`（防 SQLite `"0"` 显示成 `1970-01-01`）。
4. **操作列与权限**：操作列用 `<div class="hw-table-actions">` 包裹 `size="small" plain` 按钮，按数量留宽（2 钮 ≥ 168px、3 钮 ≥ 240px、4 钮 ≥ 290px）；按钮权限用 `v-auth="'module/controller/action'"`。
5. **桌面端 (Tauri 2)**：共享类型在 `src/types/shared-api.d.ts`；涉及请求基址/外链走 `src/utils/platform.ts`，联调在 `server/.env` 配 `HW_CORS_ORIGINS=https://tauri.localhost,http://127.0.0.1:15174`。

## 三、常用命令

```bash
pnpm check          # 类型检查 + oxlint + 单测 + 构建验证
pnpm build:sync     # 打包并同步到 server/public/admin/
pnpm desktop:check  # 校验 Tauri 桌面端与 Cargo
```
