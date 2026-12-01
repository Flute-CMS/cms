<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\LegacyDriverBridge;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\RecordingProcessor;
use RuntimeException;

require_once __DIR__ . '/Fixtures/helpers.php';

/** A legacy driver is still driven by PaymentProcessor::handlePayment(); the bridge only reports. */
final class LegacyDriverBridgeTest extends FluteTestCase
{
    public function test_delegates_to_the_legacy_handler_exactly_once(): void
    {
        $processor = new RecordingProcessor();

        $outcome = ( new LegacyDriverBridge($processor) )->handle('examplegateway');

        self::assertSame(['examplegateway'], $processor->handled);
        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        self::assertSame([], $processor->credits, 'the bridge credits nothing by itself');
    }

    public function test_already_paid_invoice_is_a_duplicate(): void
    {
        $processor = new RecordingProcessor();
        $processor->throw = new InvoiceAlreadyPaidException('Invoice is already paid');

        self::assertSame(
            OutcomeStatus::Duplicate,
            ( new LegacyDriverBridge($processor) )->handle('examplegateway')->status,
        );
    }

    public function test_any_failure_of_the_legacy_handler_is_a_rejection(): void
    {
        $processor = new RecordingProcessor();

        $processor->throw = new PaymentException('Signature mismatch');
        self::assertSame(
            OutcomeStatus::Rejected,
            ( new LegacyDriverBridge($processor) )->handle('examplegateway')->status,
        );

        $processor->throw = new RuntimeException('driver TypeError');
        self::assertSame(
            OutcomeStatus::Rejected,
            ( new LegacyDriverBridge($processor) )->handle('examplegateway')->status,
        );
    }

    public function test_our_own_failure_is_a_retry_not_a_rejection(): void
    {
        $processor = new RecordingProcessor();
        $processor->throw = new RetryLater('database down');

        self::assertSame(
            OutcomeStatus::Retry,
            ( new LegacyDriverBridge($processor) )->handle('examplegateway')->status,
        );
    }
}
