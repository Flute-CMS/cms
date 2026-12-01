<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateStakesAndSubjectViews extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('subject_views')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 48, 'comment' => ''])
        ->addColumn('subject_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('views', 'bigInteger', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['subject_type', 'subject_id'], [
            'name' => 'flute_subject_views_index_subject_type_subject_id_6ad15661e01eb',
            'unique' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('stakes')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('purse', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('owner_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('amount', 'bigInteger', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('payout', 'bigInteger', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('status', 'enum', [
            'nullable' => false,
            'defaultValue' => 'held',
            'values' => ['held', 'released', 'settled', 'expired'],
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('source_ref', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 96, 'comment' => ''])
        ->addColumn('group_ref', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 96, 'comment' => ''])
        ->addColumn('reason', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('expires_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('settled_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['source', 'source_ref'], ['name' => 'flute_stakes_index_source_source_ref_6ad15661e0403', 'unique' => true])
        ->addIndex(['source', 'group_ref'], ['name' => 'flute_stakes_index_source_group_ref_6ad15661e0407', 'unique' => false])
        ->addIndex(['status', 'expires_at'], ['name' => 'flute_stakes_index_status_expires_at_6ad15661e040a', 'unique' => false])
        ->addIndex(['purse', 'owner_id', 'status'], [
            'name' => 'flute_stakes_index_purse_owner_id_status_6ad15661e040e',
            'unique' => false,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('stakes')->drop();
        $this->table('subject_views')->drop();
    }
}
