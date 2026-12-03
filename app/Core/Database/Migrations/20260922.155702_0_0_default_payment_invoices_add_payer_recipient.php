<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class PaymentInvoicesAddPayerRecipient extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('payment_invoices')) {
            return;
        }

        if ($this->database()->table('payment_invoices')->hasColumn('payer_id')) {
            return;
        }

        $this->table('payment_invoices')
        ->addColumn('recipient_source', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('payer_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['payer_id'], ['name' => 'flute_payment_invoices_index_payer_id_6ab2a54e884eb', 'unique' => false])
        ->addForeignKey(['payer_id'], 'users', ['id'], [
            'name' => 'flute_payment_invoices_foreign_payer_id_6ab2a54e884f3',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->update();
    }

    public function down(): void
    {
        if (
            !$this->database()->hasTable('payment_invoices')
            || !$this->database()->table('payment_invoices')->hasColumn('payer_id')
        ) {
            return;
        }

        $this->table('payment_invoices')
        ->dropForeignKey(['payer_id'])
        ->dropIndex(['payer_id'])
        ->dropColumn('recipient_source')
        ->dropColumn('payer_id')
        ->update();
    }
}
