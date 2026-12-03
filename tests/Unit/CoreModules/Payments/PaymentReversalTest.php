<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class PaymentReversalTest extends FluteTestCase
{
    public function test_a_full_refund_needs_only_the_invoice_and_the_gateway_event(): void
    {
        $reversal = new PaymentReversal(PaymentReversalType::Refund, 'tx_1', 're_1');

        self::assertNull($reversal->amountMinor);
        self::assertFalse($reversal->cumulative);
    }

    public function test_an_event_id_of_the_column_width_and_one_minor_unit_are_accepted(): void
    {
        $reversal = new PaymentReversal(PaymentReversalType::Refund, 'tx_1', str_repeat('e', 191), 1);

        self::assertSame(1, $reversal->amountMinor);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: ?int}> */
    public static function malformed(): iterable
    {
        yield 'blank transaction' => [' ', 're_1', null];
        yield 'blank event id' => ['tx_1', ' ', null];
        yield 'event id past the column' => ['tx_1', str_repeat('e', 192), null];
        yield 'zero amount' => ['tx_1', 're_1', 0];
        yield 'negative amount' => ['tx_1', 're_1', -1];
    }

    #[DataProvider('malformed')]
    public function test_a_malformed_reversal_is_refused(
        string $transactionId,
        string $eventId,
        ?int $amountMinor,
    ): void {
        $this->expectException(InvalidArgumentException::class);

        new PaymentReversal(PaymentReversalType::Refund, $transactionId, $eventId, $amountMinor);
    }
}
