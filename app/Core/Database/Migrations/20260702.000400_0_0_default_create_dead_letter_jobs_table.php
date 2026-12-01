<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Creates `dead_letter_jobs` (DLQ for exhausted queue jobs) for installs that
 * never got it from the removed SystemHealth ensure-path. Mirrors
 * {@see \Flute\Core\Database\Entities\DeadLetterJob}.
 */
class CreateDeadLetterJobsTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('dead_letter_jobs')) {
            return;
        }

        $this->table('dead_letter_jobs')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('type', 'string', ['nullable' => false, 'size' => 255])
            ->addColumn('payload', 'json', ['nullable' => false])
            ->addColumn('attempts', 'integer', ['nullable' => false, 'defaultValue' => 0])
            ->addColumn('last_error', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('failed_at', 'datetime', ['nullable' => false])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['failed_at'], ['name' => 'idx_dead_letter_jobs_failed', 'unique' => false])
            ->create();
    }

    public function down(): void
    {
        if ($this->database()->hasTable('dead_letter_jobs')) {
            $this->table('dead_letter_jobs')->drop();
        }
    }
}
