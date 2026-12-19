<?php
declare(strict_types=1);

namespace core\plugin;

use core\support\SchemaHelper;
use think\App;
use think\facade\Cache;
use Throwable;

/**
 * 插件主类基类。每个插件在 plugins/{name}/Plugin.php 中定义：
 *
 *   namespace plugins\demo;
 *   class Plugin extends \core\plugin\Plugin {
 *       public function events(): array {
 *           return ['AdminLoginAfter' => [listener\LoginLog::class]];
 *       }
 *   }
 *
 * 生命周期（由 PluginManager 调用）：
 *   install()   安装：执行迁移/初始化数据之后调用
 *   enable()    启用
 *   disable()   禁用
 *   upgrade()   升级：$from 为旧版本号
 *   uninstall() 卸载：删除菜单、迁移回滚之前调用
 *   boot()      每次请求：插件启用状态下在应用初始化阶段调用，可注册路由/中间件/服务
 *
 * 详见 docs/插件系统规范.md
 */
abstract class Plugin
{
    public function __construct(protected App $app, protected PluginInfo $info)
    {
    }

    public function info(): PluginInfo
    {
        return $this->info;
    }

    /**
     * 事件监听声明：['事件名' => [监听类或闭包, ...]]
     * 详见 docs/插件系统规范.md
     */
    public function events(): array
    {
        return [];
    }

    public function boot(): void
    {
    }

    public function install(): void
    {
    }

    public function uninstall(): void
    {
    }

    public function enable(): void
    {
    }

    public function disable(): void
    {
    }

    public function upgrade(string $from): void
    {
    }

    /**
     * 读取插件配置（plugin 表 config 字段，后台“插件配置”页维护）
     */
    protected function config(?string $key = null, mixed $default = null): mixed
    {
        $config = $this->app->make(PluginManager::class)->getConfig($this->info->name);
        return $key === null ? $config : ($config[$key] ?? $default);
    }

    protected function hasTable(string $table): bool
    {
        return SchemaHelper::hasTable($table);
    }

    protected function hasColumn(string $table, string $column): bool
    {
        return SchemaHelper::hasColumn($table, $column);
    }

    protected function ensureColumn(string $table, string $column, string $definition): bool
    {
        return SchemaHelper::ensureColumn($table, $column, $definition);
    }

    protected function hasIndex(string $table, string $indexName): bool
    {
        return SchemaHelper::hasIndex($table, $indexName);
    }

    protected function ensureIndex(string $table, string $indexName, array $columns, array $mysqlPrefixLens = []): bool
    {
        return SchemaHelper::ensureIndex($table, $indexName, $columns, $mysqlPrefixLens);
    }

    /**
     * 按版本号缓存哨兵自动同步插件静态资源（plugins/{name}/public -> public/plugins/{name}）
     * 异常仅记日志，绝不阻断正常请求。
     */
    protected function syncPublicIfNeeded(): bool
    {
        $name = $this->info->name;
        $src = plugin_path($name) . 'public';
        if (!is_dir($src)) {
            return false;
        }

        $cacheKey = 'hw:plugin:public_sync:' . $name;
        $target = AssetPublisher::target($name);
        try {
            $cachedVersion = Cache::get($cacheKey);
            if ($cachedVersion === $this->info->version && is_dir($target)) {
                return false;
            }
            AssetPublisher::publish($name);
            Cache::set($cacheKey, $this->info->version, 86400);
            return true;
        } catch (Throwable $e) {
            try {
                $this->app->log->warning("[plugin:{$name}] syncPublicIfNeeded failed: " . $e->getMessage());
            } catch (Throwable) {
            }
            return false;
        }
    }
}
