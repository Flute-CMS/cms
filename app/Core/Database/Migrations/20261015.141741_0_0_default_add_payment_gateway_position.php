<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddPaymentGatewayPosition extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_gateways')
        ->addColumn('position', 'integer', ['nullable' => false, 'defaultValue' => 0, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_gateways')
        ->dropColumn('position')
        ->update();
    }
}
