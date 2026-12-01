<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Built-in crash aggregation tables (zero-config error report).
 *
 * Scoped by hand from the generated schema diff to ONLY the two new tables —
 * the raw diff also bundled unrelated pre-existing entity/DB drift (json column
 * retypes on social_networks/builder_assets/etc.) which is out of scope here.
 */
class OrmDefaultCreateCrashAggregationTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('crash_groups')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('fingerprint', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('exception_class', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('message', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('file', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('line', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('count', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('first_seen', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('last_seen', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('resolved_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['fingerprint'], ['name' => 'flute_crash_groups_index_fingerprint_6a2e68f51c58b', 'unique' => true])
        ->addIndex(['last_seen'], ['name' => 'flute_crash_groups_index_last_seen_6a2e68f51c58d', 'unique' => false])
        ->addIndex(['resolved_at'], ['name' => 'flute_crash_groups_index_resolved_at_6a2e68f51c58f', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();

        $this->table('crash_occurrences')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('payload', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('group_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['group_id'], ['name' => 'flute_crash_occurrences_index_group_id_6a2e68f51c35b', 'unique' => false])
        ->addIndex(['group_id', 'created_at'], [
            'name' => 'flute_crash_occurrences_index_group_id_created_at_6a2e68f51c608',
            'unique' => false,
        ])
        ->addForeignKey(['group_id'], 'crash_groups', ['id'], [
            'name' => 'flute_crash_occurrences_foreign_group_id_6a2e68f51c360',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('crash_occurrences')->drop();
        $this->table('crash_groups')->drop();
    }
}
