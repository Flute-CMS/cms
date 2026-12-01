<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Add `status_code` to `redirects`: 301 (moved for good, search engines pass
 * the ranking on) or 302 (temporary). Existing rules keep answering 302.
 */
class OrmDefaultAddRedirectStatusCode extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->table('redirects')->hasColumn('status_code')) {
            return;
        }

        $this->table('redirects')
            ->addColumn('status_code', 'integer', ['nullable' => false, 'default' => 302])
            ->update();
    }

    public function down(): void
    {
        if (!$this->database()->table('redirects')->hasColumn('status_code')) {
            return;
        }

        $this->table('redirects')->dropColumn('status_code')->update();
    }
}
