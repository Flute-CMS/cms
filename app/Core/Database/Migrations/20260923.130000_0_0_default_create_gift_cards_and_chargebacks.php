<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Chargeback records (purchase block). The file name still says gift_cards: an earlier
 * draft also created voucher tables, and the name is what the migrations table
 * tracks — {@see OrmDefaultDropGiftCards} removes those tables where they exist.
 */
class OrmDefaultCreateGiftCardsAndChargebacks extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_chargebacks')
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
        ->addColumn('amount', 'decimal', [
            'nullable' => false,
            'defaultValue' => null,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('reason', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 255, 'comment' => ''])
        ->addColumn('banned', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('resolved_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('invoice_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('resolvedBy_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['user_id'], ['name' => 'flute_payment_chargebacks_index_user_id_6ab2d826dce79', 'unique' => false])
        ->addIndex(['invoice_id'], ['name' => 'flute_payment_chargebacks_index_invoice_id_6ab2d826dce95', 'unique' => true])
        ->addIndex(['resolvedBy_id'], [
            'name' => 'flute_payment_chargebacks_index_resolvedby_id_6ab2d826dceab',
            'unique' => false,
        ])
        ->addIndex(['user_id', 'resolved_at'], ['name' => '119855bbb32072e1be33cf4371d38f80', 'unique' => false])
        ->addForeignKey(['user_id'], 'users', ['id'], [
            'name' => 'flute_payment_chargebacks_foreign_user_id_6ab2d826dce81',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addForeignKey(['invoice_id'], 'payment_invoices', ['id'], [
            'name' => 'flute_payment_chargebacks_foreign_invoice_id_6ab2d826dce99',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addForeignKey(['resolvedBy_id'], 'users', ['id'], [
            'name' => 'flute_payment_chargebacks_foreign_resolvedby_id_6ab2d826dceae',
            'delete' => 'SET NULL',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('payment_chargebacks')->drop();
    }
}
