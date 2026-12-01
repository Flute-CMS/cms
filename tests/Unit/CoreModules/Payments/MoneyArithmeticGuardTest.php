<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Amounts are integers (Minor) or Gateway\Money: a float step on an amount loses cents, so none may come back.
 */
final class MoneyArithmeticGuardTest extends FluteTestCase
{
    private const ROOTS = [
        'app/Core/Modules/Payments',
        'app/Core/Modules/Admin/Packages/Payment',
        'app/Core/Modules/Admin/Packages/Currency',
        'app/Core/Services/Concerns/UserService',
        'app/Core/Services/BalanceHistoryService.php',
    ];

    private const MONEY_ENTITIES = [
        'PaymentInvoice',
        'PaymentGateway',
        'Currency',
        'PromoCode',
        'BalanceHistory',
        'PaymentChargeback',
        'PaymentReversalRecord',
        'PurchaseRecord',
        'User',
    ];

    /** A stored amount read back as float: `(float) $row['amount']`, `(float) $invoice->originalAmount`. */
    private const STORED_AMOUNT_AS_FLOAT =
        '/\(float\)\s*\(?\s*\$\w+(?:->\w+)*(?:\?->|->|\[[\'"])'
            . '(?:amount|original_amount|originalAmount|balance|balance_after|balanceAfter'
            . '|credited_amount|creditedAmount|balance_delta|balanceDelta)\b/';

    /** @return iterable<string, array{0: string}> */
    public static function sources(): iterable
    {
        foreach (self::ROOTS as $root) {
            $path = self::projectPath($root);
            $files = is_file($path) ? [$path] : ProjectFiles::under($path);

            foreach ($files as $file) {
                if (str_ends_with($file, '.php') && !str_contains($file, '/lang/')) {
                    yield substr($file, strlen(self::projectPath()) + 1) => [$file];
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function test_no_float_arithmetic_on_money(string $file): void
    {
        $source = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression(
            '/\*\s*100(?:\.0+)?\s*[),]/',
            $source,
            'a float times a hundred is not minor units: Minor::of()',
        );
        self::assertDoesNotMatchRegularExpression(
            '/minor\w*\s*\/\s*100\b/i',
            $source,
            'minor units back to major: Minor::major() / Minor::decimal()',
        );

        if (!str_ends_with($file, '.blade.php')) {
            self::assertDoesNotMatchRegularExpression(
                self::STORED_AMOUNT_AS_FLOAT,
                $source,
                'a stored amount goes to Minor::of() as the string the database returned',
            );
        }
    }

    public function test_the_guard_recognises_what_it_forbids(): void
    {
        foreach ([
            '(int) round($amount * 100)',
            'round(( $invoice->amount ) * 100)',
            'intval($sum * 100.0, 10)',
        ] as $bad) {
            self::assertMatchesRegularExpression('/\*\s*100(?:\.0+)?\s*[),]/', $bad);
        }

        self::assertMatchesRegularExpression('/minor\w*\s*\/\s*100\b/i', '$paidMinor / 100');
        self::assertMatchesRegularExpression('/minor\w*\s*\/\s*100\b/i', '$minor/100');

        foreach ([
            "(float) \$row['amount']",
            "(float) \$row['original_amount']",
            '(float) $invoice->originalAmount',
            '(float) ( $user?->balance ?? 0 )',
            '(float) $record->invoice->creditedAmount',
        ] as $bad) {
            self::assertMatchesRegularExpression(self::STORED_AMOUNT_AS_FLOAT, $bad);
        }

        foreach (['(float) $data[\'fee\']', 'Minor::of((string) $row[\'amount\'])', '$started * 1000)'] as $fine) {
            self::assertDoesNotMatchRegularExpression(self::STORED_AMOUNT_AS_FLOAT, $fine);
            self::assertDoesNotMatchRegularExpression('/\*\s*100(?:\.0+)?\s*[),]/', $fine);
        }
    }

    public function test_money_entities_declare_no_float_column(): void
    {
        foreach (self::MONEY_ENTITIES as $entity) {
            $source = (string) file_get_contents(self::projectPath("app/Core/Database/Entities/{$entity}.php"));

            self::assertDoesNotMatchRegularExpression(
                '/type:\s*[\'"](?:float|double|real)/',
                $source,
                "{$entity}: amounts are decimal(10,2), rates decimal(18,8), percents decimal(5,2)",
            );
        }
    }
}
