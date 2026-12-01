<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangeBalancePurchasesAddRefundedAmount extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('balance_purchases')
        ->addColumn('refunded_amount', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('balance_purchases')
        ->dropColumn('refunded_amount')
        ->update();
    }
}
