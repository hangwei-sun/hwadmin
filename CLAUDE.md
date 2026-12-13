# HwAdmin Agent 快速入口

当前框架版本：`1.7.4`。用户描述需求后，直接做出可预览、可用的业务应用，不要把需求转成框架底座审计。

## 必读文档（按需看，不用全读）
- 新手起步与模板选择：[START_HERE.md](START_HERE.md)
- 目录边界、哪些能改/不能改、常用命令：[AGENTS.md](AGENTS.md)
- 分端细则：[后端 server/AGENTS.md](server/AGENTS.md) · [管理端 admin-ui/AGENTS.md](admin-ui/AGENTS.md) · [移动端 admin-ui/mobile/AGENTS.md](admin-ui/mobile/AGENTS.md)

## 4 条底线
1. **业务放安全区**：新业务放 `server/plugins/` 或独立业务控制器/模型，**不要改 `server/core/` 和系统内置控制器**。
2. **改前端记得同步**：改了 `admin-ui/` 必须跑 `pnpm --dir admin-ui check && pnpm --dir admin-ui build:sync`，别删 `server/public/admin/hwadmin-official-ui.json`。
3. **改表先备份**：改表写 Phinx 迁移 + `MenuSync`，生产上线前先跑 `python3 scripts/backup_restore.py backup`；业务开发只改 `app_version`，别改框架版本号。
4. **交付前自检**：跑 `php think hw:test`、`pnpm --dir admin-ui check` 与 `php think hw:doctor --mode=prod --json`，然后把预览地址、已完成功能和下一步告诉用户。
