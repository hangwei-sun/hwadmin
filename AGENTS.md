# HwAdmin Agent 开发速查指南

> 先看 [START_HERE.md](START_HERE.md)。用户提业务需求时，直接做业务应用（建表、写接口、做页面），不要改框架内核 `server/core/`，也不要把需求变成框架自检。

## 一、目录一览

```text
hwadmin/
├── admin-ui/              # 管理端前端（Vue 3 + TS + Element Plus）
│   ├── mobile/            # 移动端 / 小程序（uni-app x .uvue，独立依赖）
│   └── src-tauri/         # Windows 桌面端（Tauri 2）
├── server/                # 后端（ThinkPHP 8.1）
│   ├── app/               # 业务代码：adminapi/ | api/ | index/ | common/
│   ├── core/              # 框架内核（升级会被覆盖，业务开发别改）
│   ├── database/migrations/ # 数据库迁移脚本（所有改表写在这里）
│   └── plugins/           # 插件目录（最推荐：升级完全不受影响）
└── scripts/               # 运维与打包脚本（hw、hw-deploy.py、backup_restore.py）
```

## 二、哪些能改、哪些别碰

| 区域 | 典型路径 | 说明 |
| :--- | :--- | :--- |
| ✅ **放心改（安全区）** | `server/plugins/{插件名}/`、`server/public/plugins/{插件名}/`<br>`server/app/adminapi\|api/controller/{业务}/`、`app/common/model\|service/{业务}/`<br>`server/database/migrations/` 新建迁移、`server/.env`、`public/uploads/`、`runtime/` | 业务与插件代码放这里，后续框架在线升级**不会覆盖**。最推荐「独立插件 + 免编译 `admin.html`」。 |
| ❌ **别直接改（内核区）** | `server/core/`、系统内置控制器（`system`/`auth`/`user`/`Index`/`Dashboard`）<br>`server/app/adminapi\|api/route/app.php`、`server/app/index/`<br>8 个内置基础模型（`Admin`/`User`/`AuthRule`/`AuthGroup`/`Config` 等） | 框架底座文件，在线升级时**会被覆盖**。 |
| ⚠️ **二开保护（前端/站点）** | `admin-ui/` 与 `server/public/admin/hwadmin-official-ui.json`<br>`server/config/hwadmin.php`、`public/.htaccess`、`public/nginx.htaccess` | 改过 `admin-ui/` 后跑 `pnpm build:sync` 会自动标记为二开前端，升级时跳过覆盖；**别删这个 json 文件**。 |

## 三、6 条核心开发规则

1. **权限与控制器**：后台接口放 `app/adminapi/controller/{模块}/{控制器}.php`，继承 `AdminController`；公开/免鉴权方法写进 `$noNeedLogin` / `$noNeedRight`；非接口方法用 `protected`/`private`。
2. **模型与接口安全**：模型继承 `UnixTimeModel` 并声明 `$allowFields`；前台公开 `app/api` 接口必须指定返回字段白名单，绝不返回密码、Token 或用户隐私列。
3. **改表与菜单**：改表一律新建 Phinx 迁移（兼容 MySQL/PG/SQLite），**别用 `ALTER` 改系统核心表原有列**；菜单在迁移里用 `MenuSync::withAdapter(...)` 同步，禁止手写 `auth_rule` SQL。**生产执行迁移前先跑 `python3 scripts/backup_restore.py backup` 备份**。
4. **本地 SQLite 路径**：统一用 `server/runtime/hwadmin.sqlite`（兼容 `runtime/dev.sqlite`），确保备份脚本能识别。
5. **菜单标题简短**：一级目录 `≤ 3` 汉字，二级菜单 `≤ 6` 汉字；手写定制代码放 `@hw-custom-start` / `@hw-custom-end` 内，重新生成时会自动保留。
6. **插件版本**：修改 `server/plugins/{name}` 后，按 `x.y.z` 规则同步递增 `plugin.json` 版本号（`scripts/publish_plugin.py` 仅限官方市场维护者发布使用）。

## 四、常用命令速查

```bash
# 在 server/ 查看现有表和接口，或一键生成三端 CRUD
php think hw:inspect --json
php think hw:crud --table=guestbook --fields="nickname:string(64),content:text" --all --with-api --with-mobile

# 执行迁移 & 构建同步管理端前端
php think migrate:run
pnpm --dir admin-ui check && pnpm --dir admin-ui build:sync

# 交付前自检
php think hw:test && php think hw:doctor --mode=prod --json
```

> 按需查阅：[后端规范](docs/后端开发规范.md) · [前端规范](docs/前端开发规范.md) · [数据库规范](docs/数据库开发规范.md) · [接口契约](docs/接口契约规范.md) · [插件规范](docs/插件系统规范.md) · [部署与运维指南](docs/部署与运维指南.md)  
> 业务开发只改 `app_version`，不要改框架版本号；推送 Git 前先 `git remote -v` 确认目标仓库，严禁把私有历史推到公开仓。
