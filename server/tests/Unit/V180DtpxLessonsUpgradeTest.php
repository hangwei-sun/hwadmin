<?php
declare(strict_types=1);

namespace tests\Unit;

use core\plugin\AssetPublisher;
use core\plugin\Plugin;
use core\plugin\PluginDispatcher;
use core\plugin\PluginInfo;
use core\support\DoctorService;
use core\support\ImageCompressor;
use core\support\SchemaHelper;
use core\support\SingleFlightCache;
use InvalidArgumentException;
use ReflectionMethod;
use tests\TestCase;
use think\facade\Cache;
use think\facade\Db;

final class V180DtpxLessonsUpgradeTest extends TestCase
{
    public function testSchemaHelperOperationsAndIdentifierGuards(): void
    {
        $this->assertSame('sqlite', SchemaHelper::driver());
        $this->assertSame('hw_', SchemaHelper::prefix());

        $table = 'hw_v180_schema_probe';
        Db::execute("DROP TABLE IF EXISTS `{$table}`");
        Db::execute("CREATE TABLE `{$table}` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `title` VARCHAR(100) NOT NULL DEFAULT '')");

        try {
            $this->assertTrue(SchemaHelper::hasTable($table));
            $this->assertTrue(SchemaHelper::hasTable('v180_schema_probe'));
            $this->assertFalse(SchemaHelper::hasTable('v180_nonexistent_tbl'));

            $this->assertTrue(SchemaHelper::hasColumn($table, 'title'));
            $this->assertFalse(SchemaHelper::hasColumn($table, 'remark'));
            $this->assertTrue(SchemaHelper::ensureColumn($table, 'remark', "VARCHAR(200) NOT NULL DEFAULT ''"));
            $this->assertTrue(SchemaHelper::hasColumn($table, 'remark'));
            $this->assertFalse(SchemaHelper::ensureColumn($table, 'remark', "VARCHAR(200) NOT NULL DEFAULT ''"));

            $this->assertFalse(SchemaHelper::hasIndex($table, 'idx_v180_title'));
            $this->assertTrue(SchemaHelper::ensureIndex($table, 'idx_v180_title', ['title']));
            $this->assertTrue(SchemaHelper::hasIndex($table, 'idx_v180_title'));
            $this->assertFalse(SchemaHelper::ensureIndex($table, 'idx_v180_title', ['title']));
        } finally {
            Db::execute("DROP TABLE IF EXISTS `{$table}`");
        }

        $this->expectException(InvalidArgumentException::class);
        SchemaHelper::hasTable('bad; DROP TABLE hw_admin');
    }

    public function testNoPreparedShowLikeStatementsRemain(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/core/support/SchemaHelper.php',
            $root . '/plugins/crud/service/CrudGeneratorService.php',
            $root . '/plugins/cms/Plugin.php',
        ];
        foreach ($files as $file) {
            $raw = (string) file_get_contents($file);
            $code = '';
            foreach (token_get_all($raw) as $token) {
                if (is_array($token)) {
                    if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                        continue;
                    }
                    $code .= $token[1];
                } else {
                    $code .= $token;
                }
            }
            $this->assertDoesNotMatchRegularExpression('/SHOW\s+(?:TABLES|COLUMNS|INDEX)[^\n;]*\bLIKE\b/i', $code, "Forbidden SHOW ... LIKE in {$file}");
            $this->assertDoesNotMatchRegularExpression('/SHOW\s+INDEX[^\n;]*\bWHERE\b[^\n;]*Key_name/i', $code, "Forbidden SHOW INDEX ... WHERE Key_name in {$file}");
        }

        $crudCode = (string) file_get_contents($root . '/plugins/crud/service/CrudGeneratorService.php');
        $this->assertStringNotContainsString('SchemaHelper', $crudCode, 'CrudGeneratorService must stay compatible with core <1.8.0');
    }

    public function testPluginDispatcherCaseInsensitiveFallbackAndPluginHelpers(): void
    {
        $pluginName = 'tmpv180dispatch';
        $pluginDir = plugin_path($pluginName);
        $ctrlDir = $pluginDir . 'controller/admin';
        $publicSrc = $pluginDir . 'public';
        $publicDst = AssetPublisher::target($pluginName);

        $this->removeDir($pluginDir);
        $this->removeDir($publicDst);
        @mkdir($ctrlDir, 0755, true);
        @mkdir($publicSrc, 0755, true);
        file_put_contents($ctrlDir . '/WxUser.php', "<?php\n");
        file_put_contents($publicSrc . '/probe.txt', 'ok-v180');

        try {
            $dispatcher = new PluginDispatcher($this->app);
            $rm = new ReflectionMethod($dispatcher, 'resolveCaseInsensitiveControllerClass');
            $rm->setAccessible(true);

            $resolved = $rm->invoke(
                $dispatcher,
                $pluginName,
                'admin',
                [],
                'wxuser',
                'Wxuser',
                "plugins\\{$pluginName}\\controller\\admin\\"
            );
            $this->assertSame("plugins\\{$pluginName}\\controller\\admin\\WxUser", $resolved);

            file_put_contents($pluginDir . 'plugin.json', json_encode([
                'name'    => $pluginName,
                'title'   => 'Temp V180',
                'version' => '1.0.0',
            ], JSON_UNESCAPED_UNICODE));
            $info = PluginInfo::fromDirectory($pluginDir);
            $plugin = new class($this->app, $info) extends Plugin {
                public function callSyncPublicIfNeeded(): bool
                {
                    return $this->syncPublicIfNeeded();
                }

                public function callHasTable(string $table): bool
                {
                    return $this->hasTable($table);
                }
            };

            $this->assertTrue($plugin->callHasTable('config'));
            Cache::delete('hw:plugin:public_sync:' . $pluginName);
            $this->assertTrue($plugin->callSyncPublicIfNeeded());
            $this->assertFileExists($publicDst . DIRECTORY_SEPARATOR . 'probe.txt');
            $this->assertSame('1.0.0', Cache::get('hw:plugin:public_sync:' . $pluginName));
            // 哨兵命中且目标目录存在时跳过重复同步
            $this->assertFalse($plugin->callSyncPublicIfNeeded());
        } finally {
            Cache::delete('hw:plugin:public_sync:' . $pluginName);
            $this->removeDir($pluginDir);
            $this->removeDir($publicDst);
        }
    }

    public function testImageCompressorBehavior(): void
    {
        $missing = ImageCompressor::compressFile(sys_get_temp_dir() . '/nonexistent_' . uniqid() . '.jpg');
        $this->assertFalse($missing['compressed']);
        $this->assertSame(0, $missing['original_size']);

        if (!extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not loaded');
        }

        $tmpSmall = sys_get_temp_dir() . '/hw_v180_small_' . uniqid() . '.png';
        $tmpLarge = sys_get_temp_dir() . '/hw_v180_large_' . uniqid() . '.jpg';
        try {
            $small = imagecreatetruecolor(120, 80);
            imagepng($small, $tmpSmall);
            $resSmall = ImageCompressor::compressFile($tmpSmall, 1600, 82);
            $this->assertFalse($resSmall['compressed']);
            $this->assertSame(120, $resSmall['width']);
            $this->assertSame(80, $resSmall['height']);

            $large = imagecreatetruecolor(2400, 1200);
            imagejpeg($large, $tmpLarge, 92);
            $resLarge = ImageCompressor::compressFile($tmpLarge, 800, 80);
            $this->assertTrue($resLarge['compressed']);
            $this->assertSame(800, $resLarge['width']);
            $this->assertSame(400, $resLarge['height']);
            $this->assertGreaterThan(0, $resLarge['final_size']);
        } finally {
            @unlink($tmpSmall);
            @unlink($tmpLarge);
        }
    }

    public function testSingleFlightCacheRememberAndForget(): void
    {
        $key = 'hw:test:sf:' . uniqid();
        $calls = 0;

        try {
            $first = SingleFlightCache::remember($key, 30, static function () use (&$calls): array {
                $calls++;
                return ['v' => 42];
            }, 15, 2);
            $this->assertSame(['v' => 42], $first);
            $this->assertSame(1, $calls);
            $this->assertSame(['v' => 42], Cache::get($key . ':stale'));

            $second = SingleFlightCache::remember($key, 30, static function () use (&$calls): array {
                $calls++;
                return ['v' => 99];
            }, 15, 2);
            $this->assertSame(['v' => 42], $second);
            $this->assertSame(1, $calls);

            SingleFlightCache::forget($key);
            $this->assertNull(Cache::get($key));
            $this->assertNull(Cache::get($key . ':stale'));
        } finally {
            SingleFlightCache::forget($key);
        }
    }

    public function testV180ConfigsRoutesAndIndexExposure(): void
    {
        $routeFile = (string) file_get_contents(dirname(__DIR__, 2) . '/app/adminapi/route/app.php');
        $this->assertStringContainsString("Route::post('system/attachment/upload', 'system.Attachment/upload')", $routeFile);
        $this->assertStringContainsString("Route::get('system/attachment/download', 'system.Attachment/download')", $routeFile);

        $expectedKeys = [
            'admin_home_mode'       => 'default',
            'admin_home_url'        => '',
            'micro_view_toolbar'    => '0',
            'upload_image_compress' => '1',
            'upload_image_max_edge' => '1600',
            'upload_image_quality'  => '82',
        ];

        $seedConfigs = require dirname(__DIR__, 2) . '/core/install/data/configs.php';
        $seedMap = [];
        foreach ($seedConfigs as $row) {
            $seedMap[$row['name']] = $row;
        }
        foreach ($expectedKeys as $name => $default) {
            $this->assertArrayHasKey($name, $seedMap, "Missing seed config {$name}");
            $this->assertSame($default, $seedMap[$name]['value']);
        }

        // 删除这 6 个键后模拟表内已有 >=15 条配置，校验 system.config/index 仍会幂等补齐
        Db::name('config')->whereIn('name', array_keys($expectedKeys))->delete();
        $this->assertGreaterThanOrEqual(15, Db::name('config')->count());
        $listResp = $this->adminGet('/adminapi/system.config/index');
        $this->assertApiSuccess($listResp);

        foreach ($expectedKeys as $name => $default) {
            $row = Db::name('config')->where('name', $name)->find();
            $this->assertNotEmpty($row, "Config {$name} was not idempotently backfilled");
            $this->assertSame($default, (string) $row['value']);
        }

        $cfgResp = $this->guestGet('/adminapi/index/config');
        $this->assertApiSuccess($cfgResp);
        foreach (['home_plugin', 'admin_home_mode', 'admin_home_url', 'micro_view_toolbar'] as $field) {
            $this->assertArrayHasKey($field, $cfgResp['data']);
        }
        $this->assertIsBool($cfgResp['data']['micro_view_toolbar']);

        $infoResp = $this->adminGet('/adminapi/index/info');
        $this->assertApiSuccess($infoResp);
        foreach (['home_plugin', 'admin_home_mode', 'admin_home_url', 'micro_view_toolbar'] as $field) {
            $this->assertArrayHasKey($field, $infoResp['data']['site']);
        }
        $this->assertIsBool($infoResp['data']['site']['micro_view_toolbar']);
    }

    public function testDoctorPluginRouteRbacDetectsNonCanonicalController(): void
    {
        $tmpRoot = sys_get_temp_dir() . '/hw_v180_doctor_' . uniqid();
        $pluginDir = $tmpRoot . '/plugins/demo_rbac';
        $ctrlDir = $pluginDir . '/controller/admin';
        @mkdir($ctrlDir, 0755, true);
        @mkdir($tmpRoot . '/runtime', 0755, true);
        @mkdir($tmpRoot . '/public/uploads', 0755, true);
        @mkdir($tmpRoot . '/public/plugins', 0755, true);
        file_put_contents($ctrlDir . '/WxUser.php', "<?php\n");

        $writeManifest = static function (string $buttonName) use ($pluginDir): void {
            $manifest = [
                'name'  => 'demo_rbac',
                'menus' => [[
                    'type'     => 'menu',
                    'name'     => 'plugin/demo_rbac/group',
                    'children' => [[
                        'type' => 'button',
                        'name' => $buttonName,
                    ]],
                ]],
            ];
            file_put_contents($pluginDir . '/plugin.json', json_encode($manifest, JSON_UNESCAPED_UNICODE));
        };

        try {
            $doctor = new DoctorService($this->app);

            $writeManifest('plugin/demo_rbac/wxuser/index');
            $warnReport = $doctor->diagnose('dev', $tmpRoot);
            $warnItem = $this->findCheck($warnReport['checks'], 'plugin_route_rbac');
            $this->assertNotNull($warnItem);
            $this->assertSame('warn', $warnItem['status']);
            $this->assertStringContainsString('wx_user', $warnItem['hint']);

            $writeManifest('plugin/demo_rbac/wx_user/index');
            $passReport = $doctor->diagnose('dev', $tmpRoot);
            $passItem = $this->findCheck($passReport['checks'], 'plugin_route_rbac');
            $this->assertNotNull($passItem);
            $this->assertSame('pass', $passItem['status']);
        } finally {
            $this->removeDir($tmpRoot);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $checks
     * @return array<string, mixed>|null
     */
    private function findCheck(array $checks, string $id): ?array
    {
        foreach ($checks as $item) {
            if (($item['id'] ?? '') === $id) {
                return $item;
            }
        }
        return null;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
