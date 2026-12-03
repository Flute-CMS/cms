<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use RuntimeException;

/**
 * Money and rate columns: float -> decimal. The conversion rounds half away from zero
 * to the new scale; a value the new type cannot hold stops the migration before any
 * table is touched. Safe to run again after a partial run.
 */
class OrmDefaultChangeMoneyColumnsToDecimal extends Migration
{
    protected const DATABASE = 'default';

    private const AMOUNT = ['precision' => 10, 'scale' => 2];

    private const PERCENT = ['precision' => 5, 'scale' => 2];

    private const RATE = ['precision' => 18, 'scale' => 8];

    /** table => column => [type options, nullable, default] */
    private const COLUMNS = [
        'payment_invoices' => [
            'amount' => [self::AMOUNT, false, null],
            'original_amount' => [self::AMOUNT, false, null],
        ],
        'balance_histories' => [
            'amount' => [self::AMOUNT, false, null],
            'balance_after' => [self::AMOUNT, false, null],
        ],
        'payment_gateways' => [
            'fee' => [self::PERCENT, false, 0],
            'bonus' => [self::PERCENT, false, 0],
            'minimum_amount' => [self::AMOUNT, true, null],
        ],
        'currencies' => [
            'minimum_value' => [self::AMOUNT, false, null],
            'exchange_rate' => [self::RATE, false, null],
            'rate_markup' => [self::PERCENT, false, 0],
        ],
        'promo_codes' => [
            'value' => [self::AMOUNT, false, null],
            'minimum_amount' => [self::AMOUNT, true, null],
        ],
    ];

    /** Added to payment_invoices: column => type options. */
    private const ADDED = ['exchange_rate' => self::RATE, 'credited_amount' => self::AMOUNT];

    public function up(): void
    {
        $this->assertValuesFit();

        foreach (self::COLUMNS as $table => $columns) {
            $blueprint = $this->table($table);
            foreach ($columns as $column => [$type, $nullable, $default]) {
                $blueprint->alterColumn($column, 'decimal', [
                    'nullable' => $nullable,
                    'defaultValue' => $default,
                    'comment' => '',
                ] + $type);
            }

            if ($table === 'payment_invoices') {
                foreach (self::ADDED as $column => $type) {
                    if (!$blueprint->getSchema()->hasColumn($column)) {
                        $blueprint->addColumn($column, 'decimal', [
                            'nullable' => true,
                            'defaultValue' => null,
                            'comment' => '',
                        ] + $type);
                    }
                }
            }

            $blueprint->update();
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $blueprint = $this->table($table);
            foreach ($columns as $column => [, $nullable, $default]) {
                $blueprint->alterColumn($column, 'float', [
                    'nullable' => $nullable,
                    'defaultValue' => $default === null ? null : (string) $default,
                    'comment' => '',
                ]);
            }

            if ($table === 'payment_invoices') {
                foreach (array_keys(self::ADDED) as $column) {
                    if ($blueprint->getSchema()->hasColumn($column)) {
                        $blueprint->dropColumn($column);
                    }
                }
            }

            $blueprint->update();
        }
    }

    /** Outside strict SQL mode an oversized value would be clamped silently. */
    private function assertValuesFit(): void
    {
        $tooLarge = [];

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => [$type]) {
                $limit = 10 ** ( $type['precision'] - $type['scale'] );
                $rows = $this->database()
                    ->select()
                    ->from($table)
                    ->where($column, '>=', $limit)
                    ->orWhere($column, '<=', -$limit)
                    ->count();

                if ($rows > 0) {
                    $tooLarge[] = "{$table}.{$column}: {$rows} row(s) at or beyond {$limit}";
                }
            }
        }

        if ($tooLarge !== []) {
            throw new RuntimeException(
                'Money columns hold values the decimal type cannot store ('
                . implode('; ', $tooLarge)
                . '). Fix those rows by hand, then run the migration again: nothing was changed.',
            );
        }
    }
}
