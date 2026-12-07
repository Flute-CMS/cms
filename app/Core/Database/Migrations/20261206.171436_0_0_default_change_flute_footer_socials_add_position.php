<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultA477dcfdff6a43f56473ecf1700641a3 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('footer_socials')
        ->addColumn('position', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('footer_socials')
        ->dropColumn('position')
        ->update();
    }
}
