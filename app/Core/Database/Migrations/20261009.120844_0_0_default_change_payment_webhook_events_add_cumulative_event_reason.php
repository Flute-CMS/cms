<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangePaymentWebhookEventsAddCumulativeEventReason extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_webhook_events')
        ->addColumn('cumulative', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('event_reason', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_webhook_events')
        ->dropColumn('cumulative')
        ->dropColumn('event_reason')
        ->update();
    }
}
