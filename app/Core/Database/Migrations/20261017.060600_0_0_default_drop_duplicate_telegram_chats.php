<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultDropDuplicateTelegramChats extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $db = $this->database();
        $seen = [];
        foreach ($db->select('id', 'chat_id')->from('telegram_chats')->orderBy('id', 'DESC')->fetchAll() as $row) {
            if (isset($seen[$row['chat_id']])) {
                $db->delete('telegram_chats', ['id' => $row['id']])->run();
            }
            $seen[$row['chat_id']] = true;
        }
    }

    public function down(): void
    {
    }
}
