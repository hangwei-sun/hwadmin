# HwAdmin 移动端开发规范 (admin-ui/mobile/)

> **上级指南**：[`../../AGENTS.md`](../../AGENTS.md)。本目录使用**纯原生 uni-app x (Vapor) + TS + Pinia + 自研 HwUI (`.uvue`)**，保持独立 `pnpm-lock.yaml`，同时支持 H5 与微信小程序。

## 一、开发 4 条铁律

1. **纯 `.uvue` + Flex UCSS**：
   - 页面和组件一律用 `.uvue` + `<script setup lang="ts">`，禁止新增 `.vue` 或引入 `unibest` / `@wot-ui/ui`。
   - 样式只用 `display: flex`（写明 `flex-direction: row` 或 `column`），禁用 `grid`、`block`、`::before`/`::after` 和 `*` 选择器。
   - **所有可见文字必须包在 `<text>` 里**（或通过 `hw-button` / `hw-tag` 的 `text` 属性传入），别在 `<view>` 下直接裸写文本。
2. **路由与组件**：
   - 新增页面放 `src/pages/` 后，必须在 `src/pages.json` 注册路径；`src/manifest.json` 保留 `uni-app-x.vapor` 配置。
   - `hw-*` 组件通过 `easycom` 自动引入，类型同步维护在 `src/types/components.d.ts`。
3. **接口与登录隔离**：
   - 仅调用后端 `/api` 前台会员接口，使用会员独立 Token，严禁读取或混用后台管理员 Token。
   - `src/types/shared-api.d.ts` 需与 `../src/types/shared-api.d.ts` 保持一致。
4. **提示与配置诊断**：外部配置诊断用 `src/utils/external-config.ts`，提示弹窗用 `src/utils/feedback.ts`（`toast` / `confirm`）；缺微信 AppID 时明确报错，别假装授权成功。

## 二、自检命令

```bash
pnpm check   # 依次运行 vue-tsc 类型检查、单测、mp-weixin 构建与 H5 构建
```
