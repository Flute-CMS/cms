<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use Flute\Core\Database\Support\TableCharset;

/** Converts nothing on a Unicode database; there is no way back, the old charset could not hold the text. */
class OrmDefaultConvertTablesToUtf8mb4 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        TableCharset::repair($this->database());
    }

    public function down(): void
    {
    }
}
