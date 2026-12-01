<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateBalancePurchases extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('balance_purchases')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('reference', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('amount', 'decimal', [
            'nullable' => false,
            'defaultValue' => null,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('ledger_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('refund_ledger_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('refunded_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['user_id'], ['name' => 'flute_balance_purchases_index_user_id_6ac8ee21bc14b', 'unique' => false])
        ->addIndex(['source', 'reference'], [
            'name' => 'flute_balance_purchases_index_source_reference_6ac8ee21bcdac',
            'unique' => true,
        ])
        ->addForeignKey(['user_id'], 'users', ['id'], [
            'name' => 'flute_balance_purchases_foreign_user_id_6ac8ee21bc15a',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('balance_purchases')->drop();
    }
}
