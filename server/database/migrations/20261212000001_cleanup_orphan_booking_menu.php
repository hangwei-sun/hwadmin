<?php
declare(strict_types=1);

use core\plugin\MenuSync;
use think\migration\Migrator;

class CleanupOrphanBookingMenu extends Migrator
{
    public function up(): void
    {
        if (!$this->hasTable('auth_rule')) {
            return;
        }

        $serverRoot = function_exists('root_path')
            ? rtrim(root_path(), "/\\")
            : dirname(__DIR__, 2);

        // 仅当未安装真实预约业务控制器时，清理孤儿「预约订单管理」菜单，避免点击 404
        $orderController = $serverRoot . DIRECTORY_SEPARATOR . 'app'
            . DIRECTORY_SEPARATOR . 'adminapi'
            . DIRECTORY_SEPARATOR . 'controller'
            . DIRECTORY_SEPARATOR . 'booking'
            . DIRECTORY_SEPARATOR . 'Order.php';

        if (is_file($orderController)) {
            return;
        }

        MenuSync::withAdapter($this->getAdapter(), static function (): void {
            MenuSync::removeNodes([
                'booking/order/index',
                'booking/order/read',
                'booking/order/edit',
                'booking/order/del',
                'booking/order/transition',
                'booking/order/saveService',
                'booking/order/saveSlot',
                'booking/order',
                'booking',
            ]);
        });
    }

    public function down(): void
    {
        // 清理孤儿菜单无需回滚注入
    }
}
