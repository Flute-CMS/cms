<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class ApiKeysAddClientId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('api_keys')
            && !$this->database()->table('api_keys')->getSchema()->hasColumn('client_id')) {
            $this->table('api_keys')
                ->addColumn('client_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 80])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('api_keys')
            && $this->database()->table('api_keys')->getSchema()->hasColumn('client_id')) {
            $this->table('api_keys')->dropColumn('client_id')->update();
        }
    }
}
