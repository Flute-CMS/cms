<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangeCommentsAddReplyToId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('comments')
        ->addColumn('reply_to_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('comments')
        ->dropColumn('reply_to_id')
        ->update();
    }
}
