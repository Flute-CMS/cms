<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use RuntimeException;

class OrmDefaultCreatePaymentWebhookEventsChangePaymentInvoices extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->assertTransactionIdsAreUnique();

        $this->table('payment_webhook_events')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('gateway', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('event_key', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('event_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('origin', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 12, 'comment' => ''])
        ->addColumn('type', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 20, 'comment' => ''])
        ->addColumn('transaction_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('external_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('amount_minor', 'bigInteger', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('currency', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 3, 'comment' => ''])
        ->addColumn('state', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 12, 'comment' => ''])
        ->addColumn('reason', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('http_method', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 4, 'comment' => ''])
        ->addColumn('ip', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 45, 'comment' => ''])
        ->addColumn('headers', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('body', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('attempts', 'integer', [
            'nullable' => false,
            'defaultValue' => 1,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('received_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('processed_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['gateway', 'event_key'], ['name' => 'b64e1cbd4d8c0f0e03de12be77aed5c4', 'unique' => true])
        ->addIndex(['gateway', 'received_at'], ['name' => '31f4ee4f4c309e95f494aea37f94b571', 'unique' => false])
        ->addIndex(['transaction_id'], [
            'name' => 'flute_payment_webhook_events_index_transaction_id_6ac8d0b627e8e',
            'unique' => false,
        ])
        ->addIndex(['state', 'received_at'], ['name' => 'a0cd20f5a57184b64e1c1c6b20c3e491', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('payment_invoices')
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'created', 'size' => 16, 'comment' => ''])
        ->addColumn('external_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('polled_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['gateway', 'external_id'], [
            'name' => 'flute_payment_invoices_index_gateway_external_id_6ac8d0b628032',
            'unique' => false,
        ])
        ->addIndex(['status', 'expires_at'], [
            'name' => 'flute_payment_invoices_index_status_expires_at_6ac8d0b628038',
            'unique' => false,
        ])
        ->alterIndex(['transaction_id'], [
            'name' => 'flute_payment_invoices_index_transaction_id_6a21eb2213f46',
            'unique' => true,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('payment_invoices')
        ->alterIndex(['transaction_id'], [
            'name' => 'flute_payment_invoices_index_transaction_id_6a21eb2213f46',
            'unique' => false,
        ])
        ->dropIndex(['gateway', 'external_id'])
        ->dropIndex(['status', 'expires_at'])
        ->dropColumn('status')
        ->dropColumn('external_id')
        ->dropColumn('expires_at')
        ->dropColumn('polled_at')
        ->update();
        $this->table('payment_webhook_events')->drop();
    }

    /** The unique index below cannot be built over duplicates; stop before any DDL runs. */
    private function assertTransactionIdsAreUnique(): void
    {
        $table = $this->database()->getPrefix() . 'payment_invoices';
        $duplicates = $this->database()
            ->query("SELECT transaction_id FROM {$table} GROUP BY transaction_id HAVING COUNT(*) > 1 LIMIT 10")
            ->fetchAll();

        if ($duplicates !== []) {
            throw new RuntimeException(
                'payment_invoices has duplicate transaction_id values ('
                . implode(', ', array_map(static fn(array $row): string => (string) $row['transaction_id'], $duplicates))
                . '). Resolve them by hand, then run the migration again: nothing was changed.',
            );
        }
    }
}
