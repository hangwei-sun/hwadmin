<?php
declare(strict_types=1);

namespace core\support;

use InvalidArgumentException;
use think\facade\Db;

/**
 * 跨数据库方言（MySQL / PostgreSQL / SQLite）幂等 Schema 探测与变更助手
 *
 * 兼容要点：
 *   - 严格校验所有表名/列名/索引名标识符为 /^[a-zA-Z0-9_]+$/；
 *   - MySQL 严禁使用 `SHOW ... LIKE ?` 或 `SHOW INDEX ... WHERE Key_name = ?`（规避禁用预处理 SHOW 语句的兼容问题），
 *     统一改为全量 `SHOW TABLES` / `SHOW COLUMNS FROM \`tbl\`` / `SHOW INDEX FROM \`tbl\`` 并在 PHP 遍历精确比对；
 *   - SQLite 使用 `sqlite_master` / `PRAGMA table_info` / `PRAGMA index_list` / `CREATE INDEX IF NOT EXISTS`；
 *   - PostgreSQL 使用 `information_schema.tables` / `information_schema.columns` / `pg_indexes` / `CREATE INDEX IF NOT EXISTS`。
 */
final class SchemaHelper
{
    public static function driver(): string
    {
        return strtolower((string) (Db::connect()->getConfig('type') ?: 'mysql'));
    }

    public static function prefix(): string
    {
        return (string) (Db::connect()->getConfig('prefix') ?: '');
    }

    public static function hasTable(string $table): bool
    {
        self::assertIdentifier($table, 'table');
        $resolved = self::resolveExistingTable($table);
        return $resolved !== null;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        self::assertIdentifier($table, 'table');
        self::assertIdentifier($column, 'column');

        $fullTable = self::resolveExistingTable($table);
        if ($fullTable === null) {
            return false;
        }

        $driver = self::driver();
        if ($driver === 'sqlite') {
            $rows = Db::query("PRAGMA table_info('{$fullTable}')");
            foreach ($rows as $row) {
                if (is_array($row) && (string) ($row['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }

        if ($driver === 'pgsql') {
            $rows = Db::query(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
                [$fullTable, $column]
            );
            return !empty($rows);
        }

        // MySQL：严禁使用 SHOW COLUMNS ... LIKE ?
        $rows = Db::query("SHOW COLUMNS FROM `{$fullTable}`");
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row['Field'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    public static function ensureColumn(string $table, string $column, string $definition): bool
    {
        self::assertIdentifier($table, 'table');
        self::assertIdentifier($column, 'column');

        $fullTable = self::resolveExistingTable($table);
        if ($fullTable === null) {
            return false;
        }

        if (self::hasColumn($fullTable, $column)) {
            return false;
        }

        $driver = self::driver();
        if ($driver === 'pgsql') {
            Db::execute("ALTER TABLE \"{$fullTable}\" ADD COLUMN \"{$column}\" {$definition}");
        } else {
            Db::execute("ALTER TABLE `{$fullTable}` ADD COLUMN `{$column}` {$definition}");
        }
        return true;
    }

    public static function hasIndex(string $table, string $indexName): bool
    {
        self::assertIdentifier($table, 'table');
        self::assertIdentifier($indexName, 'index');

        $fullTable = self::resolveExistingTable($table);
        if ($fullTable === null) {
            return false;
        }

        $driver = self::driver();
        if ($driver === 'sqlite') {
            $rows = Db::query("PRAGMA index_list('{$fullTable}')");
            foreach ($rows as $row) {
                if (is_array($row) && (string) ($row['name'] ?? '') === $indexName) {
                    return true;
                }
            }
            return false;
        }

        if ($driver === 'pgsql') {
            $rows = Db::query(
                'SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? AND indexname = ?',
                [$fullTable, $indexName]
            );
            return !empty($rows);
        }

        // MySQL：严禁使用 SHOW INDEX ... WHERE Key_name = ?
        $rows = Db::query("SHOW INDEX FROM `{$fullTable}`");
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row['Key_name'] ?? '') === $indexName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 幂等创建普通索引
     *
     * @param string[]           $columns         索引列名列表
     * @param array<string, int> $mysqlPrefixLens MySQL 前缀索引长度映射 ['col' => 191]
     */
    public static function ensureIndex(
        string $table,
        string $indexName,
        array $columns,
        array $mysqlPrefixLens = []
    ): bool {
        self::assertIdentifier($table, 'table');
        self::assertIdentifier($indexName, 'index');
        if (empty($columns)) {
            throw new InvalidArgumentException('Index columns cannot be empty');
        }
        foreach ($columns as $col) {
            if (!is_string($col)) {
                throw new InvalidArgumentException('Index column name must be a string');
            }
            self::assertIdentifier($col, 'column');
        }

        $fullTable = self::resolveExistingTable($table);
        if ($fullTable === null) {
            return false;
        }

        if (self::hasIndex($fullTable, $indexName)) {
            return false;
        }

        $driver = self::driver();
        if ($driver === 'sqlite') {
            $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
            Db::execute("CREATE INDEX IF NOT EXISTS `{$indexName}` ON `{$fullTable}` ({$colSql})");
            return true;
        }

        if ($driver === 'pgsql') {
            $colSql = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $columns));
            Db::execute("CREATE INDEX IF NOT EXISTS \"{$indexName}\" ON \"{$fullTable}\" ({$colSql})");
            return true;
        }

        // MySQL
        $parts = [];
        foreach ($columns as $c) {
            $len = isset($mysqlPrefixLens[$c]) ? (int) $mysqlPrefixLens[$c] : 0;
            $parts[] = $len > 0 ? "`{$c}`({$len})" : "`{$c}`";
        }
        $colSql = implode(', ', $parts);
        Db::execute("CREATE INDEX `{$indexName}` ON `{$fullTable}` ({$colSql})");
        return true;
    }

    private static function assertIdentifier(string $identifier, string $label): void
    {
        if ($identifier === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $identifier)) {
            throw new InvalidArgumentException("Invalid SQL {$label} identifier: {$identifier}");
        }
    }

    /**
     * 解析实际存在的表名（先精确匹配传入表名，未命中且不含前缀时再匹配 prefix + table）
     */
    private static function resolveExistingTable(string $table): ?string
    {
        $candidates = [$table];
        $prefix = self::prefix();
        if ($prefix !== '' && !str_starts_with($table, $prefix)) {
            $prefixed = $prefix . $table;
            self::assertIdentifier($prefixed, 'table');
            $candidates[] = $prefixed;
        }

        $driver = self::driver();
        if ($driver === 'sqlite') {
            foreach ($candidates as $candidate) {
                $rows = Db::query(
                    "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
                    [$candidate]
                );
                if (!empty($rows)) {
                    return $candidate;
                }
            }
            return null;
        }

        if ($driver === 'pgsql') {
            foreach ($candidates as $candidate) {
                $rows = Db::query(
                    'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?',
                    [$candidate]
                );
                if (!empty($rows)) {
                    return $candidate;
                }
            }
            return null;
        }

        // MySQL：严禁使用 SHOW TABLES LIKE ?
        $rows = Db::query('SHOW TABLES');
        $existing = [];
        foreach ($rows as $row) {
            $name = is_array($row) ? (string) reset($row) : (string) $row;
            if ($name !== '') {
                $existing[$name] = true;
            }
        }
        foreach ($candidates as $candidate) {
            if (isset($existing[$candidate])) {
                return $candidate;
            }
        }
        return null;
    }
}
