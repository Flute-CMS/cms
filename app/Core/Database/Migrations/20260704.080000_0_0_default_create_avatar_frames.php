<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateAvatarFrames extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('avatar_frames')) {
            $this->table('avatar_frames')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => false])
                ->addColumn('image', 'string', ['nullable' => false, 'size' => 500])
                ->addColumn('active', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['active'], ['name' => 'idx_avatar_frames_active', 'unique' => false])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('avatar_frames')) {
            $this->table('avatar_frames')->drop();
        }
    }
}
