<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddUserOnboarding extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('users')
        ->addColumn('onboarding', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('users')
        ->dropColumn('onboarding')
        ->update();
    }
}
