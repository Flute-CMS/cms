<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault0ebd02b7f55a2d24ce49e1615b665e94 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('audit_logs')
        ->addIndex(['created_at'], ['name' => 'flute_audit_logs_index_created_at_6ad31e17255f0', 'unique' => false])
        ->update();

        $this->table('notifications')
        ->addIndex(['viewed', 'created_at'], [
            'name' => 'flute_notifications_index_viewed_created_at_6ad31e1725627',
            'unique' => false,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('notifications')
        ->dropIndex(['viewed', 'created_at'])
        ->update();

        $this->table('audit_logs')
        ->dropIndex(['created_at'])
        ->update();
    }
}
