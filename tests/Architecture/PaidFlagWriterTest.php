<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Only PaymentCreditor::credit() may mark an invoice paid: it alone locks the row, credits the balance and writes the
 * ledger and audit rows. A second writer would flag an invoice paid that credited nothing.
 */
final class PaidFlagWriterTest extends FluteTestCase
{
    private const CREDITOR = 'app/Core/Modules/Payments/Processors/PaymentCreditor.php';

    public function test_payment_creditor_is_the_only_writer_of_the_paid_flag(): void
    {
        self::assertSame([self::CREDITOR], $this->filesMatching('/isPaid\s*=\s*true/'));
    }

    public function test_payment_creditor_is_the_only_writer_of_the_paid_status(): void
    {
        self::assertSame(
            [self::CREDITOR],
            $this->filesMatching('/InvoiceStates::PAID|self::PAID|status[\'"]?\]?\s*(?:=>|=)\s*[\'"]paid[\'"]/'),
        );
    }

    /** @return list<string> */
    private function filesMatching(string $pattern): array
    {
        $writers = [];
        // Git-ignored modules differ from checkout to checkout; a module pins its own writers in its own tests.
        // A released migration backfilled history once and never runs on a live invoice again.
        $skip = [self::projectPath('app/Modules'), self::projectPath('app/Core/Database/Migrations')];
        foreach (ProjectFiles::under(self::projectPath('app'), skip: $skip) as $file) {
            if (preg_match($pattern, (string) file_get_contents($file)) === 1) {
                $writers[] = str_replace('\\', '/', substr($file, strlen(self::projectPath()) + 1));
            }
        }

        return $writers;
    }
}
