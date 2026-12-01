<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangePlatformInstallationAddLinkState extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('platform_installation')
        ->addColumn('platform_keys', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('last_sync_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('last_error', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('platform_installation')
        ->dropColumn('last_error')
        ->dropColumn('last_sync_at')
        ->dropColumn('platform_keys')
        ->update();
    }
}
