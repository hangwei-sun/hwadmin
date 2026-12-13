<?php
declare(strict_types=1);

use core\plugin\MenuSync;
use think\migration\Migrator;

class CleanupOrphanV150GuestbookMenu extends Migrator
{
    public function up(): void
    {
        if (!$this->hasTable('auth_rule')) {
            return;
        }

        // 仅清理测试夹具遗留的孤儿菜单，绝不触碰正常的 guestbook 菜单
        MenuSync::withAdapter($this->getAdapter(), static function (): void {
            MenuSync::removeNodes(['v150_guestbook_custom/index', 'v150_guestbook_custom']);
        });
    }

    public function down(): void
    {
        // 清理孤儿菜单无需回滚
    }
}
