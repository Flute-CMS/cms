<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault1fa49f4c0cdce0a66b3b347416ee9a46 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('staff_members')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('joined_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('left_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['user_id'], ['name' => 'flute_staff_members_index_user_id_6acff794a5b32', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('staff_norms')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('group_key', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 64, 'comment' => ''])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('conditions', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('reward', 'decimal', [
            'nullable' => true,
            'defaultValue' => null,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('warn_on_fail', 'boolean', [
            'nullable' => false,
            'defaultValue' => true,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('is_active', 'boolean', [
            'nullable' => false,
            'defaultValue' => true,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['group_key', 'server_id'], [
            'name' => 'flute_staff_norms_index_group_key_server_id_6acff794a5bea',
            'unique' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('staff_period_rows')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('period_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('player_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('group_key', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 64, 'comment' => ''])
        ->addColumn('values', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('norm', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('norm_met', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('skip_reason', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('reward', 'decimal', [
            'nullable' => true,
            'defaultValue' => null,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('warn', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('decision', 'string', ['nullable' => false, 'defaultValue' => 'pending', 'size' => 8, 'comment' => ''])
        ->addColumn('comment', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('decided_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['period_id', 'user_id'], [
            'name' => 'flute_staff_period_rows_index_period_id_user_id_6acff794a5c52',
            'unique' => true,
        ])
        ->addIndex(['user_id', 'period_id'], [
            'name' => 'flute_staff_period_rows_index_user_id_period_id_6acff794a5c54',
            'unique' => false,
        ])
        ->addIndex(['player_id'], ['name' => 'flute_staff_period_rows_index_player_id_6acff794a5c57', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('staff_periods')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('starts_on', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 10, 'comment' => ''])
        ->addColumn('ends_on', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 10, 'comment' => ''])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'draft', 'size' => 8, 'comment' => ''])
        ->addColumn('computed_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('closed_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('closed_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['starts_on', 'ends_on', 'server_id'], ['name' => 'ed8b79b92d5467bbdcdd121a8704c914', 'unique' => true])
        ->addIndex(['status'], ['name' => 'flute_staff_periods_index_status_6acff794a5d6e', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('staff_periods')->drop();
        $this->table('staff_period_rows')->drop();
        $this->table('staff_norms')->drop();
        $this->table('staff_members')->drop();
    }
}
