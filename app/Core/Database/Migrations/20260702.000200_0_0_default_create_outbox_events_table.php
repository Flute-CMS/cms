<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Creates `outbox_events` (transactional outbox, no ORM entity — consumed by
 * OutboxService via raw queries). Replaces the SystemHealth
 * EnsureOutboxMigration raw-SQL ensure; guarded by hasTable().
 */
class CreateOutboxEventsTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('outbox_events')) {
            return;
        }

        $this->table('outbox_events')
            ->addColumn('id', 'bigPrimary', ['nullable' => false, 'unsigned' => true])
            ->addColumn('event', 'string', ['nullable' => false, 'size' => 255])
            ->addColumn('payload', 'json', ['nullable' => false])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('dispatched_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addIndex(['dispatched_at', 'created_at'], ['name' => 'idx_outbox_pending', 'unique' => false])
            ->create();
    }

    public function down(): void
    {
        if ($this->database()->hasTable('outbox_events')) {
            $this->table('outbox_events')->drop();
        }
    }
}
