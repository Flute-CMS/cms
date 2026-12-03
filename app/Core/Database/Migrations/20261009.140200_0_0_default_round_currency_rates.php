<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Data only. A rate that lived in a float column carries the float's binary tail into
 * the decimal one (1.1 -> 1.10000002); a float holds seven significant digits, so that
 * is what is kept. Safe to run twice.
 */
class OrmDefaultRoundCurrencyRates extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $database = $this->database();
        $rows = $database->select('id', 'exchange_rate')->from('currencies')->where('exchange_rate', '>', 0)->fetchAll();

        // Rounded here: SQL has no integer cast spelled the same on MySQL, MariaDB and PostgreSQL.
        foreach ($rows as $row) {
            $rate = (float) $row['exchange_rate'];
            $database
                ->update('currencies', ['exchange_rate' => round($rate, 6 - (int) floor(log10($rate)))], ['id' => $row['id']])
                ->run();
        }
    }

    public function down(): void
    {
    }
}
