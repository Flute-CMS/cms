<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Throwable;

/**
 * Lets a legacy (Omnipay) driver answer the webhook address: its request goes to handlePayment() unchanged.
 */
final class LegacyDriverBridge
{
    public function __construct(
        private readonly PaymentProcessor $processor,
    ) {
    }

    public function handle(string $adapter): WebhookOutcome
    {
        try {
            $this->processor->handlePayment($adapter);
        } catch (InvoiceAlreadyPaidException) {
            logs()->info('payments.webhook.duplicate', ['gateway' => $adapter]);

            return new WebhookOutcome(OutcomeStatus::Duplicate, null, 'already_paid');
        } catch (RetryLater) {
            return new WebhookOutcome(OutcomeStatus::Retry, null, 'internal_error');
        } catch (Throwable $e) {
            logs()->warning('payments.webhook.failed', ['gateway' => $adapter, 'error' => $e->getMessage()]);

            return new WebhookOutcome(OutcomeStatus::Rejected, null, 'legacy_failed');
        }

        logs()->info('payments.webhook.processed', ['gateway' => $adapter]);

        return new WebhookOutcome(OutcomeStatus::Accepted);
    }
}
