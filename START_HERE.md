# 把需求交给你的 AI，开始创造

把 HwAdmin 开发包解压到 AI 工作区后，直接用大白话告诉 AI 你想做什么即可，例如：
> 请先看 `START_HERE.md`，帮我做一个装修公司官网，要有案例展示、在线留言和管理后台，先能本地预览。

---

## 一、可选起步模板（按需使用）

> **说明**：如果只是安装通用后台或自己从零建表开发，**不需要运行下面任何模板**；只有刚好要做官网、通用业务后台或预约小程序时，再选一个模板起步。

| 用户想做什么 | AI 执行命令（Windows 用 `./hw.ps1`，Linux/WSL 用 `./hw`） | 自动准备内容 |
| :--- | :--- | :--- |
| 企业官网 / 展示站 | `./hw start website --name "应用名称"` | 官网前台、文章与询盘管理 |
| 通用业务后台 | `./hw start admin --name "应用名称"` | 项目/任务演示后台与菜单 |
| 预约小程序 + 后台 | `./hw start miniapp --name "应用名称"` | 预约订单后台 + uni-app x 小程序 |

- 加 `--prepare-only` 可仅初始化环境不阻塞启动服务；已有项目重复运行不会覆盖业务代码。
- 本地默认使用 SQLite，默认后台账号 `admin / Admin12345`，无需让用户先装 MySQL 或手填 `.env`。

---

## 二、给 AI 的 4 条极简工作流

1. **直接做功能，别写长篇空话**：先用合理默认值把页面和数据库跑起来，让用户能点、能看，再按反馈微调。
2. **先看边界再改代码**：改代码前先看 [AGENTS.md](AGENTS.md) 的「哪些能改、哪些别碰」表格（业务放 `server/plugins/` 或独立业务目录，别改 `server/core/`）。
3. **常用开发命令**：在 `server/` 用 `php think hw:inspect --json` 查表与路由；新建表和增删改查优先用 `php think hw:crud --all`；改完前端跑 `pnpm --dir admin-ui check && pnpm --dir admin-ui build:sync`。
4. **确认效果后再上线**：先向用户一次问清服务器/宝塔方式、域名（小程序加问 AppID），备份数据库后按 [部署与运维指南](docs/部署与运维指南.md) 上线并实测访问。

---

## 可选：标准项目需求与部署模板

> 留空项按默认值推进；**不要在此填写服务器密码、数据库密码或 AppSecret**。

```yaml
应用名称: ""            # 例：星辰装修设计
起步模板: "none"        # none(纯框架自建) | website(官网) | admin(后台) | miniapp(预约小程序)
目标终端: ["PC管理后台", "Web前台页面"] # 可选增补: 移动端H5 | 微信小程序 | Windows桌面端
核心模块与字段:
  - "示例模块 -> 名称、状态、排序"
目标部署方式: "仅本地预览" # 仅本地预览 | 宝塔面板(Nginx+PHP8.3,运行目录/server/public) | Docker Compose | 原生Linux
生产数据库: "MySQL 8.0"   # MySQL 8.0+ | PostgreSQL 16+ | SQLite
域名或AppID: ""
```
