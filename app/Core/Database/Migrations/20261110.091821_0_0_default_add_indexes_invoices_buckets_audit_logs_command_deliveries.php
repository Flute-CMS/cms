<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCbd5d42b17caf51d9f2ad2ba1cf41bfe extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_invoices')
        ->addIndex(['is_paid', 'paid_at'], [
            'name' => 'flute_payment_invoices_index_is_paid_paid_at_6af2e15dd4b88',
            'unique' => false,
        ])
        ->addIndex(['created_at'], ['name' => 'flute_payment_invoices_index_created_at_6af2e15dd4b96', 'unique' => false])
        ->update();
        $this->table('buckets')
        ->addIndex(['expires_at'], ['name' => 'flute_buckets_index_expires_at_6af2e15dd4c27', 'unique' => false])
        ->update();
        $this->table('audit_logs')
        ->addIndex(['entity', 'entity_id'], [
            'name' => 'flute_audit_logs_index_entity_entity_id_6af2e15dd4c48',
            'unique' => false,
        ])
        ->update();
        $this->table('command_deliveries')
        ->addIndex(['identity_type', 'identity_value', 'status'], [
            'name' => 'feaedc33c2efd82f5ac9b88fcddab8cf',
            'unique' => false,
        ])
        ->addIndex(['status', 'updated_at'], [
            'name' => 'flute_command_deliveries_index_status_updated_at_6af2e15dd4c71',
            'unique' => false,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('command_deliveries')
        ->dropIndex(['identity_type', 'identity_value', 'status'])
        ->dropIndex(['status', 'updated_at'])
        ->update();
        $this->table('audit_logs')
        ->dropIndex(['entity', 'entity_id'])
        ->update();
        $this->table('buckets')
        ->dropIndex(['expires_at'])
        ->update();
        $this->table('payment_invoices')
        ->dropIndex(['is_paid', 'paid_at'])
        ->dropIndex(['created_at'])
        ->update();
    }
}
