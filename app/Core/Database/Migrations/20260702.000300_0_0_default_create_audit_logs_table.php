<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Creates `audit_logs` for installs that never got it from the removed
 * SystemHealth ensure-path. Mirrors {@see \Flute\Core\Database\Entities\AuditLog}.
 * No FK to users on purpose: historical installs have mixed signedness on
 * users.id and a strict FK made the old ensure silently fail on them.
 */
class CreateAuditLogsTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('audit_logs')) {
            return;
        }

        $this->table('audit_logs')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('actor_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('action', 'string', ['nullable' => false, 'size' => 255])
            ->addColumn('entity', 'string', ['nullable' => false, 'size' => 255])
            ->addColumn('entity_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
            ->addColumn('payload', 'json', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('ip', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['actor_id', 'created_at'], ['name' => 'idx_audit_logs_actor_created', 'unique' => false])
            ->addIndex(['action'], ['name' => 'idx_audit_logs_action', 'unique' => false])
            ->addIndex(['entity'], ['name' => 'idx_audit_logs_entity', 'unique' => false])
            ->create();
    }

    public function down(): void
    {
        if ($this->database()->hasTable('audit_logs')) {
            $this->table('audit_logs')->drop();
        }
    }
}
