<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * `telegram_chats`: the private chat the site bot writes to, per user
 * (linked by the one-time /start deep link).
 */
class OrmDefaultCreateTelegramChats extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('telegram_chats')) {
            return;
        }

        $this->table('telegram_chats')
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'size' => 11, 'autoIncrement' => true])
        ->addColumn('user_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'size' => 11])
        ->addColumn('chat_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32])
        ->addColumn('username', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null])
        ->addIndex(['user_id'], ['name' => 'flute_telegram_chats_index_user_id', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        if (!$this->database()->hasTable('telegram_chats')) {
            return;
        }

        $this->table('telegram_chats')->drop();
    }
}
