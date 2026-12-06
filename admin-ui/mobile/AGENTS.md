# HwAdmin 移动端 Agent 协同契约与规范 (admin-ui/mobile/)

> **适用范围**：面向所有在 `admin-ui/mobile/` 目录下开发、优化通用移动端、H5 与微信小程序的 AI 智能体。  
> **上级基线**：项目根目录 [`../../AGENTS.md`](../../AGENTS.md)。

---

## 一、技术栈与工程定位

- **工程独立性**：`admin-ui/mobile/` 保持**独立依赖与独立锁文件** (`pnpm-lock.yaml`)，不与管理端 `admin-ui` 混用依赖。
- **技术选型**：**纯原生 uni-app x (Vapor) + TypeScript + Pinia + 自研轻量 HwUI (`.uvue`)**。已彻底移除 `unibest`、`@wot-ui/ui`、`UnoCSS` 与旧 `.vue` 页面体系。
- **目标终端**：同时支持 **H5 网页** 与 **微信小程序 (WeChat Mini Program)**。
- **接口对接**：对接后端 `/api` 应用（前台会员体系），使用会员独立令牌 (`UserAuth`)，与后台管理端管理员令牌物理隔离。

---

## 二、目录结构规范

```
admin-ui/mobile/
├── src/
│   ├── api/                # 前台与会员 API 请求封装（user.ts、member.ts 等）
│   ├── components/         # HwUI 轻量自研组件（hw-button、hw-tag、hw-field、hw-popup，均为 .uvue）
│   ├── http/               # uni.request 封装、统一拦截器与会员 Token 注入
│   ├── pages/              # 主包业务页面（*.uvue）
│   ├── pages-components/   # 分包组件与主题演示页（*.uvue）
│   ├── store/              # Pinia 状态管理（member.ts 会员状态）
│   ├── styles/             # UCSS 公共样式（common.scss）
│   ├── types/              # TypeScript 类型声明（shared-api.d.ts、components.d.ts）
│   ├── utils/              # 工具函数（external-config.ts、feedback.ts）
│   ├── App.uvue            # 应用根组件
│   ├── main.ts             # 应用入口
│   ├── manifest.json       # uni-app x (Vapor) 清单（含 "uni-app-x": { "vapor": true }）
│   ├── pages.json          # 显式页面路由、easycom (^hw-*) 与 tabBar 配置
│   └── uni.scss            # 品牌色与设计令牌
├── tests/                  # HTTP 协议与 uni-app x 架构契约测试
├── tsconfig.json           # 运行时与 uni-uts-v1 构建配置（不设 types 字段）
├── tsconfig.typecheck.json # vue-tsc 类型检查配置（启用 .uvue 与 @dcloudio/types）
└── package.json
```

---

## 三、uni-app x (Vapor) 核心开发铁律

1. **纯 `.uvue` 与 UCSS 约束**：
   - 所有页面与组件必须使用 `.uvue` 与 `<script setup lang="ts">`，严禁新增 `.vue` 文件或引入 `unibest` / `@wot-ui/ui`。
   - **纯 Flex UCSS**：仅使用 `display: flex` 布局（明确写明 `flex-direction: row` 或 `column`），严禁使用 `display: grid`、`display: block`、`::before`/`::after` 伪元素或 `*` 通配选择器。
   - **全文本 `<text>` 包裹**：所有可见文本节点必须包裹在 `<text>` 标签中（或通过 `hw-button` / `hw-tag` 的 `text` 属性传入），严禁在 `<view>` 下直接裸写文本。
2. **静态配置与 easycom**：
   - `src/manifest.json` 必须保留 `"uni-app-x": { "vapor": true, "styleIsolationVersion": "2", "vapor-render-target": "bytecode", "vapor-default-script-lang": "ts" }`。
   - 新增页面放入 `src/pages/` 或分包目录后，必须同步在 `src/pages.json` 显式注册路径与样式。
   - 自研组件通过 `easycom` 映射 `"^hw-(.*)": "@/components/hw-$1/hw-$1.uvue"` 自动按需引入，并在 `src/types/components.d.ts` 保持全局组件类型同步。
3. **会话与令牌隔离**：
   - 移动端仅使用 `/api` 前台会员接口与会员 Token，严禁混入或读取后台管理员 Token。
   - `src/types/shared-api.d.ts` 必须与 `../src/types/shared-api.d.ts` 保持逐字节一致。
4. **可选基础能力与错误诊断**：
   - 缺少微信小程序配置（`VITE_WECHAT_MP_APPID` / 后端 `WECHAT_MP_APPID`、`WECHAT_MP_SECRET`）时，必须返回明确诊断提示，严禁伪造授权成功。
   - 涉及外部配置诊断时统一使用 `src/utils/external-config.ts`，提示弹窗统一使用 `src/utils/feedback.ts`（`toast` / `confirm`）。
5. **本地质量与双端全构建闸门**：
   - 提交前必须在 `admin-ui/mobile`（或通过根目录 `pnpm --dir admin-ui mobile:check`）全量通过：
     ```bash
     pnpm check
     ```
     该命令依次执行 `type-check` (`vue-tsc -p tsconfig.typecheck.json --noEmit`)、`test` (`node --test tests/*.test.mjs`)、`build` (`mp-weixin`) 与 `build:h5`。
