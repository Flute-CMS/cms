<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault2bd235a9f4870cd02e44757125203b8d extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_invoices')
        ->alterForeignKey(['currency_id'], 'currencies', ['id'], [
            'name' => 'flute_payment_invoices_foreign_currency_id_6a21eb2213c44',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->alterForeignKey(['promoCode_id'], 'promo_codes', ['id'], [
            'name' => 'flute_payment_invoices_foreign_promocode_id_6a21eb2213c35',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->update();
        $this->table('payment_reversals')
        ->alterColumn('gateway_amount_minor', 'bigInteger', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_reversals')
        ->alterColumn('gateway_amount_minor', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('payment_invoices')
        ->alterForeignKey(['currency_id'], 'currencies', ['id'], [
            'name' => 'flute_payment_invoices_foreign_currency_id_6a21eb2213c44',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->alterForeignKey(['promoCode_id'], 'promo_codes', ['id'], [
            'name' => 'flute_payment_invoices_foreign_promocode_id_6a21eb2213c35',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->update();
    }
}
