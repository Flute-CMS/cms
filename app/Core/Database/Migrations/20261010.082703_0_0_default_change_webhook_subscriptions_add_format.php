<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangeWebhookSubscriptionsAddFormat extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('webhook_subscriptions')
        ->addColumn('format', 'string', ['nullable' => false, 'defaultValue' => 'json', 'size' => 16, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('webhook_subscriptions')
        ->dropColumn('format')
        ->update();
    }
}
