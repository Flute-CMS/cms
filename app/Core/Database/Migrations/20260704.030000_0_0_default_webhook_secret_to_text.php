<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class WebhookSecretToText extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        // The encrypted signing secret is ~288 chars — a varchar(255) silently
        // dropped the insert. Widen to text.
        if ($this->database()->hasTable('webhook_subscriptions')) {
            $this->table('webhook_subscriptions')
                ->alterColumn('secret', 'text', ['nullable' => false])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('webhook_subscriptions')) {
            $this->table('webhook_subscriptions')
                ->alterColumn('secret', 'string', ['nullable' => false, 'size' => 255])
                ->update();
        }
    }
}
