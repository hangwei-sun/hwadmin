# HwAdmin 后端开发规范 (server/)

> **上级指南**：目录安全边界（哪些能改/哪些别碰）与公共规则见根目录 [`../AGENTS.md`](../AGENTS.md)。

## 一、版本与目录

- **版本分离**：框架基座版本为 `1.8.0`（仅维护框架时改）；日常业务开发只改 `server/config/hwadmin.php` 里的 `app_version` 或 `hw.project.json`，**别改框架版本和 `server/core/`**。
- **目录分工**：
  - `app/adminapi/`：后台接口（继承 `core\base\AdminController`）
  - `app/api/`：前台/小程序接口（继承 `core\base\ApiController`）
  - `app/common/`：公共服务（`service/`）、模型（`model/`）、验证器（`validate/`）
  - `database/migrations/`：Phinx 迁移脚本（唯一改表入口，兼容 MySQL / PG / SQLite）
  - `plugins/`：独立插件（升级完全隔离，最推荐）

## 二、后端编码 5 条铁律

1. **控制器**：后台控制器免登录/免鉴权必须显式声明 `$noNeedLogin` / `$noNeedRight`；非 HTTP 接口方法必须用 `protected` 或 `private`，别随意加 `public` 方法。
2. **服务层与模型**：复杂查询、状态流转放 `app/common/service/`。模型继承 `core\base\UnixTimeModel`，必须声明 `$type`（含 `id`/`status`/`create_time`/`update_time` 为 `integer`，防 SQLite 返回字符串 `"0"`）和 `$allowFields` 白名单。
3. **CrudTrait 钩子**：重写生命周期钩子时对齐基类签名：`beforeWrite(array $data, ?\think\Model $row = null): array`（必须返回 `$data`）和 `afterWrite(\think\Model $row, array $data, bool $isNew): void`。
4. **迁移与菜单**：改表写 Phinx 迁移，**严禁 `ALTER`/删除系统核心表原有列**；菜单只能走 `MenuSync::withAdapter(...)`，禁止手写 `auth_rule` 原生 SQL。生产迁移前先备份数据库。
5. **测试断言**：`tests/Feature/` 继承 `tests\TestCase`，用 `$this->adminGet/adminPost` 等方法直接拿 JSON 数组，统一用 `$this->assertApiSuccess($res)` / `$this->assertApiFail($res, ...)` 断言。

## 三、后端自检命令

```bash
composer test                   # PHPUnit 全量测试
bash scripts/wsl-dev.sh lint    # php -l 语法检查
bash scripts/wsl-dev.sh smoke   # 冒烟测试
```
