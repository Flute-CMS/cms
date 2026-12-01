<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class StudioSiteLayers extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('site_layers')) {
            $this->table('site_layers')
                ->addColumn('layer', 'string', ['nullable' => false, 'size' => 32])
                ->addColumn('draft', 'longText', ['nullable' => false])
                ->addColumn('published', 'longText', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('revision', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('published_revision', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('updated_by', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->setPrimaryKeys(['layer'])
                ->create();
        }

        if (!$this->database()->hasTable('site_versions')) {
            $this->table('site_versions')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addColumn('user_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('note', 'string', ['nullable' => false, 'size' => 255, 'defaultValue' => ''])
                ->addColumn('snapshot', 'longText', ['nullable' => false])
                ->setPrimaryKeys(['id'])
                ->create();
        }

        if ($this->database()->hasTable('site_drafts')) {
            $this->table('site_drafts')->drop();
        }
    }

    public function down(): void
    {
        foreach (['site_versions', 'site_layers'] as $table) {
            if ($this->database()->hasTable($table)) {
                $this->table($table)->drop();
            }
        }

        if (!$this->database()->hasTable('site_drafts')) {
            $this->table('site_drafts')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('draft', 'longText', ['nullable' => false])
                ->addColumn('published', 'longText', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('previous', 'longText', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('revision', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('editing_by', 'string', ['nullable' => true, 'size' => 255, 'defaultValue' => null])
                ->addColumn('editing_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('published_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }
}
