<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreatePlatformCloudCredentialTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('platform_cloud_credential')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'defaultValue' => null,
                'size' => 11,
                'autoIncrement' => true,
                'unsigned' => false,
                'zerofill' => false,
                'comment' => '',
            ])
            ->addColumn('key_id', 'string', [
                'nullable' => false,
                'defaultValue' => null,
                'size' => 64,
                'comment' => '',
            ])
            ->addColumn('full_key', 'text', [
                'nullable' => false,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('hmac_secret', 'text', [
                'nullable' => false,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('retiring', 'boolean', [
                'nullable' => false,
                'defaultValue' => false,
                'comment' => '',
            ])
            ->addColumn('retiring_until', 'datetime', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->addColumn('active', 'boolean', [
                'nullable' => false,
                'defaultValue' => true,
                'comment' => '',
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'comment' => '',
            ])
            ->addIndex(['key_id'], [
                'name' => 'flute_platform_cloud_credential_index_key_id',
                'unique' => false,
            ])
            ->addIndex(['active'], [
                'name' => 'flute_platform_cloud_credential_index_active',
                'unique' => false,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('platform_cloud_credential')->drop();
    }
}
