<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddUserLocale extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('users')
        ->addColumn('locale', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 8, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('users')
        ->dropColumn('locale')
        ->update();
    }
}
