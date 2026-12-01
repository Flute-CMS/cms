<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * `server_online_hours`: hourly online-count buckets per server (peak, sum,
 * samples) behind the server page's Players tab. Pruned by the retention task.
 *
 * Generated with `generate:migration`, then trimmed to this table: the diff also
 * carried unrelated live-schema drift (json/longText, column sizes) that is not
 * this change's to apply.
 */
class OrmDefaultCreateServerOnlineHours extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('server_online_hours')) {
            return;
        }

        $this->table('server_online_hours')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('hour_start', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('peak', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('total', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('samples', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['server_id', 'hour_start'], ['name' => '41e22793c210625ccbc5efc14a8f8e4f', 'unique' => true])
        ->addIndex(['hour_start'], ['name' => 'flute_server_online_hours_index_hour_start_6ab3ee5c9b7b5', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        if (!$this->database()->hasTable('server_online_hours')) {
            return;
        }

        $this->table('server_online_hours')->drop();
    }
}
