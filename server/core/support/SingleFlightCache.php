<?php
declare(strict_types=1);

namespace core\support;

use think\facade\Cache;
use Throwable;

/**
 * 缓存防击穿助手（Redis NX 互斥锁 + Stale-While-Revalidate 快照兜底）
 *
 * 非 Redis 驱动下自动平滑退化为常规回源并写入主缓存与 stale 快照。
 */
final class SingleFlightCache
{
    public static function remember(
        string $key,
        int $ttl,
        callable $loader,
        int $staleTtl = 15,
        int $lockTtl = 2
    ): mixed {
        $staleKey = $key . ':stale';
        $lockKey = $key . ':lock';

        try {
            $cached = Cache::get($key);
            if ($cached !== null) {
                return $cached;
            }
        } catch (Throwable) {
        }

        $redis = self::getRedisHandler();
        $locked = false;

        if ($redis !== null) {
            try {
                $locked = (bool) $redis->set($lockKey, '1', ['nx', 'ex' => max(1, $lockTtl)]);
            } catch (Throwable) {
                $locked = false;
            }

            if (!$locked) {
                try {
                    $stale = Cache::get($staleKey);
                    if ($stale !== null) {
                        return $stale;
                    }
                } catch (Throwable) {
                }
            }
        }

        try {
            $value = $loader();
            if ($value !== null) {
                $mainTtl = max(1, $ttl);
                $fullStaleTtl = max($mainTtl + max(0, $staleTtl), max(0, $staleTtl));
                try {
                    Cache::set($key, $value, $mainTtl);
                    if ($fullStaleTtl > 0) {
                        Cache::set($staleKey, $value, $fullStaleTtl);
                    }
                } catch (Throwable) {
                }
            }
            return $value;
        } finally {
            if ($locked && $redis !== null) {
                try {
                    $redis->del($lockKey);
                } catch (Throwable) {
                }
            }
        }
    }

    public static function forget(string $key): void
    {
        $staleKey = $key . ':stale';
        $lockKey = $key . ':lock';

        foreach ([$key, $staleKey, $lockKey] as $k) {
            try {
                Cache::delete($k);
            } catch (Throwable) {
            }
        }

        $redis = self::getRedisHandler();
        if ($redis !== null) {
            try {
                $redis->del($lockKey);
            } catch (Throwable) {
            }
        }
    }

    private static function getRedisHandler(): ?object
    {
        try {
            $store = Cache::store();
            $handler = is_object($store) && method_exists($store, 'handler') ? $store->handler() : null;
            if (is_object($handler) && method_exists($handler, 'set') && method_exists($handler, 'del')) {
                return $handler;
            }
        } catch (Throwable) {
        }
        return null;
    }
}
