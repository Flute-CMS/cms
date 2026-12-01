<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentWebhookEvent;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Payments\Contracts\AnswersGatewayCalls;
use Flute\Core\Modules\Payments\Contracts\GatewayDriver;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\Concerns\AppliesGatewayEvents;
use Flute\Core\Modules\Payments\Gateway\Support\NotificationMasker;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The single entry for what a GatewayDriver reports; it writes no money itself, the processor's guarded paths do.
 * Each notification leaves a masked journal row; a verified event is applied once per key.
 *
 * Not final: the protected methods are the database and rate-limit seams the unit tests replace.
 */
class GatewayIntake
{
    use AppliesGatewayEvents;

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly PaymentProcessor $processor,
        private readonly EventDispatcher $events,
        private readonly EventJournal $journal,
        private readonly InvoiceStates $states,
    ) {
    }

    /** Verify, apply and answer one incoming gateway request (webhook or payer return). */
    public function handle(string $gatewayId, Request $request, NotificationKind $kind): Response
    {
        try {
            return $this->respond($gatewayId, $request, $kind);
        } catch (Throwable $e) {
            // Our own failure (database, driver conflict) says nothing about the
            // notification: the gateway must send it again, and no limit is spent.
            logs()->error('payments.intake.unavailable', ['gateway' => $gatewayId, 'error' => $e::class]);

            return self::plain('', 503);
        }
    }

    private function respond(string $gatewayId, Request $request, NotificationKind $kind): Response
    {
        $driver = $this->registry->native($gatewayId);
        $gateway = $driver !== null ? $this->enabledGateway($gatewayId) : null;

        if ($driver === null || $gateway === null) {
            return self::plain('', 404);
        }

        $definition = $driver->definition();
        $notification = Notification::fromRequest($request, $kind);

        if ($kind === NotificationKind::Return && !$definition->parsesReturn) {
            return self::plain('', 404);
        }

        if (
            $kind === NotificationKind::Webhook
            && $notification->method !== 'POST'
            && !( $notification->method === 'GET' && $definition->allowsGet )
        ) {
            return self::plain('Method not allowed', 405);
        }

        $ip = (string) $request->getClientIp();

        // Before parse(): a driver without a signature confirms the payment by calling
        // the gateway, and a flood of forged requests must not turn into a flood of calls.
        $charged = false;
        if ($this->invalidLimitReached($gatewayId, $ip)) {
            if ($this->invalidLimitExceeded($gatewayId, $ip)) {
                return self::plain('Too many invalid webhook attempts', 429);
            }

            $charged = true;
        }

        $context = $this->registry->context($gateway);
        $http = $this->snapshot($definition, $context, $notification);

        if ($driver instanceof AnswersGatewayCalls) {
            return $this->serve($driver, $notification, $context, $gateway, $http, [$ip, $charged]);
        }

        $outcome = $this->receive($driver, $notification, $context, $gatewayId, $http);

        logs()->info('payments.intake.' . $outcome->status->value, [
            'gateway' => $gatewayId,
            'origin' => $kind->value,
            'type' => $outcome->event?->type->value,
            'reason' => $outcome->reason,
        ]);

        if ($outcome->status === OutcomeStatus::Rejected) {
            if (!$charged && $this->invalidLimitExceeded($gatewayId, $ip)) {
                return self::plain('Too many invalid webhook attempts', 429);
            }

            // Unverified requests are journaled only within the limit above, so a
            // flood cannot fill the table.
            if ($outcome->event === null) {
                $this->journal->note(
                    $gatewayId,
                    $kind->value,
                    PaymentWebhookEvent::STATE_REJECTED,
                    $outcome->reason,
                    $http,
                );
            }
        }

        try {
            $response = $driver->acknowledge($notification, $outcome->in($context));
        } catch (Throwable $e) {
            // A broken acknowledge() must not turn an applied payment into a retry storm.
            logs()->error('payments.intake.acknowledge_failed', ['gateway' => $gatewayId, 'error' => $e::class]);
            $response = AbstractGatewayDriver::defaultAcknowledgement($definition, $outcome);
        }

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Apply an already verified event without HTTP (polling, refund from the site,
     * a gateway with its own route).
     */
    public function apply(GatewayEvent $event, string $gatewayId, string $origin): WebhookOutcome
    {
        return $this->applyOnce($event, $gatewayId, $origin, []);
    }

    /**
     * @param array<string, string> $http
     * @param array{string, bool} $caller address, and whether the invalid-attempt limit was already taken
     */
    private function serve(
        AnswersGatewayCalls $driver,
        Notification $notification,
        GatewayContext $context,
        PaymentGatewayEntity $gateway,
        array $http,
        array $caller,
    ): Response {
        $gatewayId = $context->gatewayId;
        $origin = $notification->kind->value;
        $desk = new GatewayDesk(
            $gatewayId,
            fn(string $tx): ?InvoiceRef => $this->invoiceReference($tx, $gateway),
            fn(GatewayEvent $event): WebhookOutcome => $this->applyOnce($event, $gatewayId, $origin, $http),
            $this->gatewayTransactions(),
        );

        try {
            $response = $driver->answer($notification, $context, $desk);
        } catch (RetryLater) {
            return self::plain('retry', 503);
        } catch (InvalidNotification) {
            $desk->refuse();
            $response = self::plain('rejected', 400);
        }

        if ($desk->refused()) {
            [$ip, $charged] = $caller;
            if (!$charged && $this->invalidLimitExceeded($gatewayId, $ip)) {
                return self::plain('Too many invalid webhook attempts', 429);
            }

            $this->journal->note(
                $gatewayId,
                $origin,
                PaymentWebhookEvent::STATE_REJECTED,
                'invalid_notification',
                $http,
            );
        } elseif (!$desk->applied()) {
            $this->journal->note($gatewayId, $origin, PaymentWebhookEvent::STATE_IGNORED, 'answered', $http);
        }

        logs()->info('payments.intake.answered', [
            'gateway' => $gatewayId,
            'refused' => $desk->refused(),
            'applied' => $desk->applied(),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    protected function invoiceReference(string $transactionId, PaymentGatewayEntity $gateway): ?InvoiceRef
    {
        $invoice = $this->findInvoice($transactionId);

        return $invoice !== null && $invoice->gateway === $gateway->adapter
            ? app(GatewayCheckout::class)->reference($invoice, $gateway)
            : null;
    }

    protected function gatewayTransactions(): GatewayTransactions
    {
        return new GatewayTransactions();
    }

    protected function enabledGateway(string $gatewayId): ?PaymentGatewayEntity
    {
        return PaymentGatewayEntity::findOne(['enabled' => true, 'adapter' => $gatewayId]);
    }

    /** Takes one invalid attempt. Same bucket and limits as the legacy webhook route. */
    protected function invalidLimitExceeded(string $gatewayId, string $ip): bool
    {
        return $this->invalidAttempt($gatewayId, $ip, false);
    }

    /**
     * Looks at the bucket without taking from it. A look does not refill the bucket
     * either, so "reached" is settled by a real attempt in {@see respond()}.
     */
    protected function invalidLimitReached(string $gatewayId, string $ip): bool
    {
        return $this->invalidAttempt($gatewayId, $ip, true);
    }

    private function invalidAttempt(string $gatewayId, string $ip, bool $lookOnly): bool
    {
        try {
            throttler()->throttle(['action' => 'payments.webhook.invalid.' . $gatewayId, $ip], 5, 60, 5, $lookOnly);
        } catch (TooManyRequestsException) {
            return true;
        }

        return false;
    }

    /** @param array<string, string> $http */
    private function receive(
        GatewayDriver $driver,
        Notification $notification,
        GatewayContext $context,
        string $gatewayId,
        array $http,
    ): WebhookOutcome {
        try {
            $event = $driver->parse($notification, $context);
        } catch (RetryLater) {
            return new WebhookOutcome(OutcomeStatus::Retry, null, 'retry_later');
        } catch (InvalidNotification) {
            return new WebhookOutcome(OutcomeStatus::Rejected, null, 'invalid_notification');
        } catch (Throwable $e) {
            // An unexpected failure before the event exists proves nothing about the
            // request: treat it as unverified. Only the class is logged — the message
            // may quote the payload.
            logs()->warning('payments.intake.parse_failed', ['gateway' => $gatewayId, 'error' => $e::class]);

            return new WebhookOutcome(OutcomeStatus::Rejected, null, 'parse_failed');
        }

        $origin = $notification->kind->value;

        if ($event === null) {
            $this->journal->note($gatewayId, $origin, PaymentWebhookEvent::STATE_IGNORED, 'irrelevant', $http);

            return new WebhookOutcome(OutcomeStatus::Ignored, null, 'irrelevant');
        }

        return $this->applyOnce($event, $gatewayId, $origin, $http);
    }

    /** @return array<string, string> masked request columns; empty when masking itself fails */
    private function snapshot(GatewayDefinition $definition, GatewayContext $context, Notification $notification): array
    {
        try {
            return NotificationMasker::for($definition, $context->settings)->snapshot($notification);
        } catch (Throwable $e) {
            // Nothing unmasked is ever stored: a payment is worth more than its trail.
            logs()->error('payments.intake.mask_failed', ['gateway' => $context->gatewayId, 'error' => $e::class]);

            return [];
        }
    }

    private static function plain(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }
}
