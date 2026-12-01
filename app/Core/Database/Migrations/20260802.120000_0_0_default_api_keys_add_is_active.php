<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class ApiKeysAddIsActive extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (
            $this->database()->hasTable('api_keys')
            && !$this->database()->table('api_keys')->hasColumn('is_active')
        ) {
            $this->table('api_keys')
                ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->update();
        }
    }

    public function down(): void
    {
        if (
            $this->database()->hasTable('api_keys')
            && $this->database()->table('api_keys')->hasColumn('is_active')
        ) {
            $this->table('api_keys')->dropColumn('is_active')->update();
        }
    }
}
