<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault8f8d4e751855528857658e1f7a654c08 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('user_notification_settings')
        ->addColumn('sound', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('mention_sound', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('user_notification_settings')
        ->dropColumn('sound')
        ->dropColumn('mention_sound')
        ->update();
    }
}
