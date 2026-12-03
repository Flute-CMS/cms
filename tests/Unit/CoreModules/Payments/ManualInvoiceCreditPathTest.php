<?php

declare(strict_types = 1);

/*
 * An empty transaction id would match every invoice that also has an empty one, so credit() refuses it before any
 * transaction: db() is stubbed per namespace to prove the refusal comes first.
 */

namespace Flute\Core\Modules\Payments\Processors {
    if (!function_exists(__NAMESPACE__ . '\\db')) {
        function db(): object
        {
            throw new \RuntimeException('db() must not be reached');
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Core\Modules\Payments\Exceptions\PaymentException;
    use Flute\Core\Modules\Payments\Processors\AmountVerifier;
    use Flute\Core\Modules\Payments\Processors\PaymentCreditor;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\EventDispatcher\EventDispatcher;

    final class ManualInvoiceCreditPathTest extends FluteTestCase
    {
        public function test_credit_refuses_an_empty_transaction_id_before_opening_a_transaction(): void
        {
            $this->expectException(PaymentException::class);
            $this->expectExceptionMessage('Cannot credit an invoice without a transaction id');

            $this->creditor()->credit('', null, static fn(): float => 0.0);
        }

        public function test_credit_refuses_a_blank_transaction_id(): void
        {
            $this->expectException(PaymentException::class);

            $this->creditor()->credit("  \t ", null, static fn(): float => 0.0);
        }

        private function creditor(): PaymentCreditor
        {
            return new PaymentCreditor(new EventDispatcher(), new AmountVerifier());
        }
    }
}
