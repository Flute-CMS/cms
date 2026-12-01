<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Database;
use Cycle\Migrations\Capsule;
use Cycle\Migrations\Migration;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/** The float to decimal migration on dirty data, run against private copies of the money tables. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoneyColumnsMigrationIntegrationTest extends IntegrationTestCase
{
    // Migrations are not autoloaded: boot() requires the two files.
    private const SCHEMA = 'Migration\\OrmDefaultChangeMoneyColumnsToDecimal';

    private const RATES = 'Migration\\OrmDefaultRoundCurrencyRates';

    private const TABLES = [
        'payment_invoices' => 'amount FLOAT NOT NULL, original_amount FLOAT NOT NULL',
        'balance_histories' => 'amount FLOAT NOT NULL, balance_after FLOAT NOT NULL',
        'payment_gateways' => 'fee FLOAT NOT NULL DEFAULT 0, bonus FLOAT NOT NULL DEFAULT 0, minimum_amount FLOAT NULL',
        'currencies' => 'minimum_value FLOAT NOT NULL, exchange_rate FLOAT NOT NULL, rate_markup FLOAT NOT NULL DEFAULT 0',
        'promo_codes' => 'value FLOAT NOT NULL, minimum_amount FLOAT NULL',
    ];

    /** Awkward amounts: binary noise, a third decimal, ties, more digits than a float keeps. */
    private const AMOUNTS = [
        19.99,
        0.1 + 0.2,
        1823.777655,
        33.335,
        2.675,
        1.005,
        0.005,
        0.004,
        -12.345,
        -0.3,
        149.99,
        4065.01,
        99999.99,
        1234567.89,
        12345.678,
        0.0,
        5000.0,
    ];

    private Database $database;

    public function test_dirty_floats_become_exact_decimals_and_the_migration_is_reversible(): void
    {
        $this->boot();

        try {
            $this->seed();
            $expected = $this->expectedBySql();

            foreach (self::AMOUNTS as $i => $amount) {
                $stored = unpack('f', pack('f', $amount))[1];
                self::assertSame(
                    number_format(round($stored, 2), 2, '.', ''),
                    $expected['amounts'][$i],
                    (string) $amount,
                );
            }

            $this->migration(self::SCHEMA)->up();
            $this->migration(self::RATES)->up();

            self::assertSame($this->decimalTypes(), $this->columnTypes());
            self::assertSame($expected['amounts'], $this->column('payment_invoices', 'amount'));
            self::assertSame($expected['amounts'], $this->column('payment_invoices', 'original_amount'));
            self::assertSame($expected['amounts'], $this->column('balance_histories', 'amount'));
            self::assertSame($expected['amounts'], $this->column('balance_histories', 'balance_after'));
            self::assertSame(
                ['1.10000000', '91.23450000', '0.01050000', '100.00000000', '0.00012346', '1234.56800000'],
                $this->column('currencies', 'exchange_rate'),
            );
            self::assertSame(['2.90', '3.50', '0.00'], $this->column('payment_gateways', 'fee'));
            // 0.015 never was a tie: a float keeps it as 0.01499999966.
            self::assertSame(['5.00', null, '0.01'], $this->column('payment_gateways', 'minimum_amount'));
            self::assertSame([null, null], $this->column('payment_invoices', 'exchange_rate', 2));
            self::assertSame([null, null], $this->column('payment_invoices', 'credited_amount', 2));

            foreach (self::AMOUNTS as $i => $amount) {
                $stored = unpack('f', pack('f', $amount))[1];
                self::assertLessThan(0.005, abs($stored - (float) $expected['amounts'][$i]), (string) $amount);
            }

            $this->migration(self::SCHEMA)->up();
            $this->migration(self::RATES)->up();
            self::assertSame($expected['amounts'], $this->column('payment_invoices', 'amount'));

            $this->migration(self::SCHEMA)->down();

            self::assertSame($this->floatTypes(), $this->columnTypes());
            self::assertSame(
                $expected['amounts'],
                $this->expectedBySql()['amounts'],
                'down keeps every value to the cent',
            );

            $this->migration(self::SCHEMA)->up();
            $this->migration(self::RATES)->up();

            self::assertSame($this->decimalTypes(), $this->columnTypes());
            self::assertSame($expected['amounts'], $this->column('balance_histories', 'amount'));
            self::assertSame('1.10000000', $this->column('currencies', 'exchange_rate', 1)[0]);
        } finally {
            $this->drop();
        }
    }

    public function test_a_value_the_decimal_cannot_hold_stops_the_migration_before_any_change(): void
    {
        $this->boot();

        try {
            $this->seed();
            $this->database->execute(
                'INSERT INTO '
                . $this->database->getPrefix()
                . 'balance_histories (amount, balance_after) VALUES (1, 250000000)',
            );

            try {
                $this->migration(self::SCHEMA)->up();
                self::fail('the migration accepted a value beyond decimal(10,2)');
            } catch (RuntimeException $e) {
                self::assertStringContainsString('balance_histories.balance_after', $e->getMessage());
            }

            self::assertSame($this->floatTypes(), $this->columnTypes());
        } finally {
            $this->drop();
        }
    }

    public function test_php_rounds_a_decimal_the_way_sql_does(): void
    {
        $this->boot();

        foreach ([
            '33.335',
            '33.3349',
            '2.675',
            '1.005',
            '0.005',
            '0.0049',
            '-12.345',
            '-0.005',
            '1823.777655',
            '99999999.994',
        ] as $value) {
            $sql = (string) db()->query('SELECT ROUND(CAST(? AS DECIMAL(30,10)), 2)', [$value])->fetchColumn();

            self::assertSame($sql === '-0.00' ? '0.00' : $sql, Minor::decimal(Minor::of($value)), $value);
        }

        // 19.99 x 91.2345 by the database and by Minor::convert()
        $sql = (string) db()
            ->query('SELECT ROUND(CAST(19.99 AS DECIMAL(10,2)) * CAST(91.2345 AS DECIMAL(18,8)), 2)')
            ->fetchColumn();
        self::assertSame($sql, Minor::decimal(Minor::convert(Minor::of(19.99), 91.2345)));
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        require_once
            self::projectPath(
                'app/Core/Database/Migrations/20261009.140131_0_0_default_change_money_columns_to_decimal.php',
            );
        require_once
            self::projectPath('app/Core/Database/Migrations/20261009.140200_0_0_default_round_currency_rates.php');

        $this->database = new Database('default', 'mny' . bin2hex(random_bytes(3)) . '_', db()->getDriver());
    }

    private function migration(string $class): Migration
    {
        $migration = ( new $class() )->withCapsule(new Capsule($this->database));
        self::assertInstanceOf(Migration::class, $migration);

        return $migration;
    }

    private function seed(): void
    {
        $prefix = $this->database->getPrefix();

        foreach (self::TABLES as $table => $columns) {
            $this->database->execute(
                "CREATE TABLE {$prefix}{$table} (id INT AUTO_INCREMENT PRIMARY KEY, {$columns}) ENGINE=InnoDB",
            );
        }

        foreach (self::AMOUNTS as $amount) {
            $this->database->execute(
                "INSERT INTO {$prefix}payment_invoices (amount, original_amount) VALUES (?, ?)",
                [$amount, $amount],
            );
            $this->database->execute(
                "INSERT INTO {$prefix}balance_histories (amount, balance_after) VALUES (?, ?)",
                [$amount, $amount],
            );
        }

        foreach ([1.1, 91.2345, 0.0105, 100, 0.000123456, 1234.5678] as $rate) {
            $this->database->execute(
                "INSERT INTO {$prefix}currencies (minimum_value, exchange_rate, rate_markup) VALUES (1, ?, 2.555)",
                [$rate],
            );
        }

        $this->database->execute(
            "INSERT INTO {$prefix}payment_gateways (fee, bonus, minimum_amount) VALUES (2.9, 0, 5), (3.5, 10, NULL), (0, 0.5, 0.015)",
        );
        $this->database->execute(
            "INSERT INTO {$prefix}promo_codes (value, minimum_amount) VALUES (10, 5), (12.345, NULL)",
        );
    }

    /**
     * @return array{amounts: list<string>}
     */
    private function expectedBySql(): array
    {
        $rows = $this->database
            ->query(
                'SELECT ROUND(CAST(amount AS DECIMAL(30,10)), 2) AS v FROM '
                . $this->database->getPrefix()
                . 'payment_invoices ORDER BY id',
            )
            ->fetchAll();

        return ['amounts' => array_map(static fn(array $row): string => (string) $row['v'], $rows)];
    }

    /** @return list<?string> */
    private function column(string $table, string $column, ?int $limit = null): array
    {
        $rows = $this->database
            ->query("SELECT {$column} AS v FROM " . $this->database->getPrefix() . "{$table} ORDER BY id")
            ->fetchAll();
        $values = array_map(static fn(array $row): ?string => $row['v'] === null ? null : (string) $row['v'], $rows);

        return $limit === null ? $values : array_slice($values, 0, $limit);
    }

    /** @return array<string, string> "table.column" => column type */
    private function columnTypes(): array
    {
        $prefix = $this->database->getPrefix();
        $rows = db()
            ->query('SELECT table_name AS t, column_name AS c, column_type AS type FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name LIKE ? AND column_name <> 'id'"
            . ' ORDER BY table_name, ordinal_position', [$prefix . '%'])
            ->fetchAll();

        $types = [];
        foreach ($rows as $row) {
            $types[substr((string) $row['t'], strlen($prefix)) . '.' . $row['c']] = (string) $row['type'];
        }

        return $types;
    }

    /** @return array<string, string> */
    private function floatTypes(): array
    {
        return array_map(static fn(): string => 'float', array_diff_key($this->decimalTypes(), [
            'payment_invoices.exchange_rate' => true,
            'payment_invoices.credited_amount' => true,
        ]));
    }

    /** @return array<string, string> */
    private function decimalTypes(): array
    {
        return [
            'balance_histories.amount' => 'decimal(10,2)',
            'balance_histories.balance_after' => 'decimal(10,2)',
            'currencies.minimum_value' => 'decimal(10,2)',
            'currencies.exchange_rate' => 'decimal(18,8)',
            'currencies.rate_markup' => 'decimal(5,2)',
            'payment_gateways.fee' => 'decimal(5,2)',
            'payment_gateways.bonus' => 'decimal(5,2)',
            'payment_gateways.minimum_amount' => 'decimal(10,2)',
            'payment_invoices.amount' => 'decimal(10,2)',
            'payment_invoices.original_amount' => 'decimal(10,2)',
            'payment_invoices.exchange_rate' => 'decimal(18,8)',
            'payment_invoices.credited_amount' => 'decimal(10,2)',
            'promo_codes.value' => 'decimal(10,2)',
            'promo_codes.minimum_amount' => 'decimal(10,2)',
        ];
    }

    private function drop(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $this->database->execute('DROP TABLE IF EXISTS ' . $this->database->getPrefix() . $table);
        }
    }
}
