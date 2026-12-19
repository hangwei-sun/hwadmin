<?php
declare(strict_types=1);

use think\migration\Migrator;

/**
 * 新增 v1.8.0 开发体验与图片自动压缩系统配置（MySQL / PostgreSQL / SQLite 幂等兼容）
 */
class AddV180DxAndUploadConfigs extends Migrator
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private const CONFIG_ITEMS = [
        [
            'group'   => 'basic',
            'name'    => 'admin_home_mode',
            'title'   => '后台工作台模式',
            'type'    => 'select',
            'value'   => 'default',
            'options' => '{"default":"默认系统控制台","custom_plugin":"自定义插件工作台"}',
            'tip'     => '选择管理员登录后的默认首页工作台：系统控制台或自定义插件工作台',
            'weight'  => 65,
        ],
        [
            'group'   => 'basic',
            'name'    => 'admin_home_url',
            'title'   => '自定义工作台路径',
            'type'    => 'string',
            'value'   => '',
            'options' => '',
            'tip'     => '后台工作台为插件接管时加载的相对路径，留空自动使用 /plugins/{home_plugin}/index.html?embed=admin',
            'weight'  => 64,
        ],
        [
            'group'   => 'basic',
            'name'    => 'micro_view_toolbar',
            'title'   => '免编译微视图调试条',
            'type'    => 'switch',
            'value'   => '0',
            'options' => '',
            'tip'     => '是否在免编译插件微视图顶部显示开发者调试控制条（生产交付建议关闭）',
            'weight'  => 63,
        ],
        [
            'group'   => 'upload',
            'name'    => 'upload_image_compress',
            'title'   => '图片上传自动压缩',
            'type'    => 'switch',
            'value'   => '1',
            'options' => '',
            'tip'     => '上传较大图片时在服务端通过 GD 自动等比缩放并矫正拍摄方向',
            'weight'  => 75,
        ],
        [
            'group'   => 'upload',
            'name'    => 'upload_image_max_edge',
            'title'   => '图片压缩最大边长 (px)',
            'type'    => 'number',
            'value'   => '1600',
            'options' => '',
            'tip'     => '服务端图片压缩最大边长（像素），默认 1600',
            'weight'  => 74,
        ],
        [
            'group'   => 'upload',
            'name'    => 'upload_image_quality',
            'title'   => '图片压缩质量 (45-95)',
            'type'    => 'number',
            'value'   => '82',
            'options' => '',
            'tip'     => 'JPEG/WebP 压缩质量（45-95），默认 82',
            'weight'  => 73,
        ],
    ];

    public function up(): void
    {
        if (!$this->hasTable('config')) {
            return;
        }

        $prefix = (string) ($this->getAdapter()->getOption('table_prefix') ?? '');
        $tableName = $prefix . 'config';
        $now = time();

        $table = $this->table('config');
        $rowsToInsert = [];
        foreach (self::CONFIG_ITEMS as $item) {
            $row = $this->fetchRow(sprintf("SELECT id FROM %s WHERE name = '%s' LIMIT 1", $tableName, $item['name']));
            if (!$row) {
                $rowsToInsert[] = [
                    'group'       => $item['group'],
                    'name'        => $item['name'],
                    'title'       => $item['title'],
                    'type'        => $item['type'],
                    'value'       => $item['value'],
                    'options'     => $item['options'],
                    'tip'         => $item['tip'],
                    'rule'        => '',
                    'weight'      => $item['weight'],
                    'create_time' => $now,
                    'update_time' => $now,
                ];
            }
        }
        if ($rowsToInsert !== []) {
            $table->insert($rowsToInsert)->saveData();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('config')) {
            return;
        }

        $prefix = (string) ($this->getAdapter()->getOption('table_prefix') ?? '');
        $tableName = $prefix . 'config';
        $names = array_map(static fn (array $item): string => "'" . $item['name'] . "'", self::CONFIG_ITEMS);
        $this->execute(sprintf('DELETE FROM %s WHERE name IN (%s)', $tableName, implode(',', $names)));
    }
}
