<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault2bbb42a043d0fdcc04886dd7a38fd015 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('notification_broadcasts')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'scheduled', 'size' => 16, 'comment' => ''])
        ->addColumn('audience', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('channels', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('title', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('content', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('icon', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('url', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('rate', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('last_user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('total', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('processed', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('reached', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('scheduled_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('finished_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('author_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['author_id'], ['name' => 'flute_notification_broadcasts_index_author_id_6ad1581cd05a9', 'unique' => false])
        ->addIndex(['status', 'scheduled_at'], ['name' => '5d46c8522141963e33189c41cdcbdbb7', 'unique' => false])
        ->addForeignKey(['author_id'], 'users', ['id'], [
            'name' => 'flute_notification_broadcasts_foreign_author_id_6ad1581cd05bf',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('notification_broadcasts')->drop();
    }
}
