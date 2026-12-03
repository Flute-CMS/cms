<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Creates `queue_jobs` (DB-backed queue, no ORM entity — consumed by
 * DatabaseQueue via raw queries). Replaces the SystemHealth
 * EnsureQueueJobsMigration raw-SQL ensure: guarded by hasTable() so installs
 * that already got the table from the old ensure-path record this migration
 * as executed without touching the schema.
 */
class CreateQueueJobsTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('queue_jobs')) {
            return;
        }

        $this->table('queue_jobs')
            ->addColumn('id', 'bigPrimary', ['nullable' => false, 'unsigned' => true])
            ->addColumn('type', 'string', ['nullable' => false, 'size' => 255])
            ->addColumn('payload', 'json', ['nullable' => false])
            ->addColumn('attempts', 'tinyInteger', ['nullable' => false, 'defaultValue' => 0, 'unsigned' => true])
            ->addColumn('available_at', 'datetime', ['nullable' => false])
            ->addColumn('reserved_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['available_at', 'reserved_at'], ['name' => 'idx_queue_jobs_available', 'unique' => false])
            ->create();
    }

    public function down(): void
    {
        if ($this->database()->hasTable('queue_jobs')) {
            $this->table('queue_jobs')->drop();
        }
    }
}
