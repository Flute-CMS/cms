<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/** Refund / dispute event log (idempotency per invoice + PSP event) and dispute state on chargebacks. */
class OrmDefaultPaymentReversals extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_reversals')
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
        ->addColumn('type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 20, 'comment' => ''])
        ->addColumn('event_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('gateway_amount_minor', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('balance_delta', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('reason', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 255, 'comment' => ''])
        ->addColumn('invoice_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('actor_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['invoice_id'], ['name' => 'flute_payment_reversals_index_invoice_id_6ab2e5e42f25b', 'unique' => false])
        ->addIndex(['actor_id'], ['name' => 'flute_payment_reversals_index_actor_id_6ab2e5e42f29a', 'unique' => false])
        ->addIndex(['invoice_id', 'event_id'], [
            'name' => 'flute_payment_reversals_index_invoice_id_event_id_6ab2e5e42f918',
            'unique' => true,
        ])
        ->addForeignKey(['invoice_id'], 'payment_invoices', ['id'], [
            'name' => 'flute_payment_reversals_foreign_invoice_id_6ab2e5e42f27b',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addForeignKey(['actor_id'], 'users', ['id'], [
            'name' => 'flute_payment_reversals_foreign_actor_id_6ab2e5e42f29f',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('payment_chargebacks')
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'lost', 'size' => 16, 'comment' => ''])
        ->addColumn('debited', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_chargebacks')
        ->dropColumn('status')
        ->dropColumn('debited')
        ->update();
        $this->table('payment_reversals')->drop();
    }
}
