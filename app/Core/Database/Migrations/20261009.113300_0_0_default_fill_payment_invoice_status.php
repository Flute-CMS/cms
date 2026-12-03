<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/** Data only: invoices paid before the status column existed. Safe to run twice. */
class OrmDefaultFillPaymentInvoiceStatus extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->update('payment_invoices', ['status' => 'paid'], ['is_paid' => true])->run();
    }

    public function down(): void
    {
    }
}
