<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreatePaymentGatewayTransactions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_gateway_transactions')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('gateway', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('external_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('transaction_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('state', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('data', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('updated_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['gateway', 'external_id'], ['name' => '2a9123fe2f63a6db3a1e6862d96eb38b', 'unique' => true])
        ->addIndex(['gateway', 'transaction_id'], ['name' => '99d5b80c1ae28c92ad9f3a7069f1f483', 'unique' => false])
        ->addIndex(['gateway', 'created_at'], ['name' => 'b17ff1cec73c09a406434257c2de67f7', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('payment_gateway_transactions')->drop();
    }
}
