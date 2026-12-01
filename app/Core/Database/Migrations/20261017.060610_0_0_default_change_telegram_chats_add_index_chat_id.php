<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCb7bff8f8a3dd3f02b36c0b2f704890a extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('telegram_chats')
        ->addIndex(['chat_id'], ['name' => 'flute_telegram_chats_index_chat_id_6ad31052d8cb3', 'unique' => true])
        ->update();
    }

    public function down(): void
    {
        $this->table('telegram_chats')
        ->dropIndex(['chat_id'])
        ->update();
    }
}
