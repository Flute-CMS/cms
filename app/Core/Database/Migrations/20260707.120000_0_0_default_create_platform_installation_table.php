<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreatePlatformInstallationTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('platform_installation')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'defaultValue' => null,
                'size' => 11,
                'autoIncrement' => true,
                'unsigned' => false,
                'zerofill' => false,
                'comment' => '',
            ])
            ->addColumn('install_uuid', 'string', [
                'nullable' => false,
                'defaultValue' => null,
                'size' => 64,
                'comment' => '',
            ])
            ->addColumn('installation_id', 'string', [
                'nullable' => true,
                'defaultValue' => null,
                'size' => 64,
                'comment' => '',
            ])
            ->addColumn('license_id', 'string', [
                'nullable' => true,
                'defaultValue' => null,
                'size' => 64,
                'comment' => '',
            ])
            ->addColumn('installation_token', 'text', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('license_key', 'text', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('canonical_domain', 'string', [
                'nullable' => true,
                'defaultValue' => null,
                'size' => 255,
                'comment' => '',
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'defaultValue' => 'inactive',
                'size' => 32,
                'comment' => '',
            ])
            ->addColumn('entitlements', 'json', [
                'nullable' => false,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('server_time', 'datetime', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('next_sync_after', 'datetime', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'comment' => '',
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'comment' => '',
            ])
            ->addIndex(['install_uuid'], [
                'name' => 'flute_platform_installation_index_install_uuid',
                'unique' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('platform_installation')->drop();
    }
}
