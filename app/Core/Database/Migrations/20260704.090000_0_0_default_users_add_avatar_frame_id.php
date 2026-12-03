<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class UsersAddAvatarFrameId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $columns = $this->database()->table('users')->getColumns();
        $names = array_map(static fn ($c) => $c->getName(), $columns);

        if (!in_array('avatar_frame_id', $names, true)) {
            $this->table('users')
                ->addColumn('avatar_frame_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addForeignKey(['avatar_frame_id'], 'avatar_frames', ['id'], [
                    'name' => 'fk_users_avatar_frame',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                    'indexCreate' => true,
                ])
                ->update();
        }
    }

    public function down(): void
    {
        $columns = $this->database()->table('users')->getColumns();
        $names = array_map(static fn ($c) => $c->getName(), $columns);

        if (in_array('avatar_frame_id', $names, true)) {
            $this->table('users')
                ->dropForeignKey(['avatar_frame_id'])
                ->dropColumn('avatar_frame_id')
                ->update();
        }
    }
}
