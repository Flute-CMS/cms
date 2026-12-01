<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddPaymentGatewayMethods extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_gateways')
        ->addColumn('methods', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_gateways')
        ->dropColumn('methods')
        ->update();
    }
}
