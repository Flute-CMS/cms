<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Cycle\Database\Exception\DatabaseException;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentWebhookEvent;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\LegacyDriverBridge;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\Support\NotificationMasker;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentsApiController extends BaseController
{
    // PSPs cannot send our CSRF token. Authenticity comes from the gateway's signature check in PaymentProcessor, not CSRF.
    #[Post('/api/lk/handle/{gateway}', withoutMiddleware: ['csrf', 'maintenance'])]
    public function handle(FluteRequest $request, string $gateway): Response
    {
        try {
            if (!$request->isMethod('POST')) {
                return $this->error('Method not allowed', 405);
            }

            $native = $this->throughGatewayDriver(payments(), $request, $gateway);
            if ($native !== null) {
                return $native;
            }

            logs()->debug('payments.webhook.incoming', [
                'gateway' => $gateway,
                'keys' => array_keys((array) $request->input()),
            ]);

            payments()->processor()->handlePayment($gateway);

            logs()->info('payments.webhook.processed', [
                'gateway' => $gateway,
            ]);

            $this->journalLegacy(payments(), $request, $gateway, PaymentWebhookEvent::STATE_PROCESSED, null);

            return $this->success('OK');
        } catch (InvoiceAlreadyPaidException) {
            // Answer success: a retry on error counted against the invalid-webhook throttle and blocked other invoices.
            logs()->info('payments.webhook.duplicate', [
                'gateway' => $gateway,
            ]);

            $this->journalLegacy(payments(), $request, $gateway, PaymentWebhookEvent::STATE_PROCESSED, 'already_paid');

            return $this->success('OK');
        } catch (RetryLater|DatabaseException $e) {
            // Our own failure, not a bad request: the gateway retries and no invalid attempt is spent.
            return $this->retryLater($request, $gateway, $e);
        } catch (Throwable $e) {
            try {
                $this->throttle('payments.webhook.invalid.' . $gateway);
            } catch (TooManyRequestsException) {
                return $this->error('Too many invalid webhook attempts', 429);
            }

            $this->journalLegacy(payments(), $request, $gateway, PaymentWebhookEvent::STATE_REJECTED, 'legacy_failed');

            logs()->warning('payments.webhook.failed', [
                'gateway' => $gateway,
                'error' => $e->getMessage(),
                'keys' => array_keys((array) $request->input()),
            ]);

            if (is_debug()) {
                throw $e;
            }

            return $this->error('some error');
        }
    }

    // GET is honoured only for a gateway driver that declares it; a legacy driver keeps its fixed answers.
    #[Post('/api/payments/{gateway}/webhook', withoutMiddleware: ['csrf', 'maintenance'])]
    #[Get('/api/payments/{gateway}/webhook', withoutMiddleware: ['csrf', 'maintenance'])]
    #[Get('/api/lk/handle/{gateway}', withoutMiddleware: ['csrf', 'maintenance'])]
    public function webhook(FluteRequest $request, string $gateway): Response
    {
        $native = $this->throughGatewayDriver(payments(), $request, $gateway);
        if ($native !== null) {
            return $native;
        }

        if (!$request->isMethod('POST')) {
            return $this->error('Method not allowed', 405);
        }

        logs()->debug('payments.webhook.incoming', [
            'gateway' => $gateway,
            'keys' => array_keys((array) $request->input()),
        ]);

        $outcome = $this->legacyBridge()->handle($gateway);

        if ($outcome->status === OutcomeStatus::Retry) {
            return $this->retryLater($request, $gateway, null);
        }

        if ($outcome->status !== OutcomeStatus::Rejected) {
            $this->journalLegacy(
                payments(),
                $request,
                $gateway,
                PaymentWebhookEvent::STATE_PROCESSED,
                $outcome->reason,
            );

            return $this->success('OK');
        }

        try {
            $this->throttle('payments.webhook.invalid.' . $gateway);
        } catch (TooManyRequestsException) {
            return $this->error('Too many invalid webhook attempts', 429);
        }

        $this->journalLegacy(payments(), $request, $gateway, PaymentWebhookEvent::STATE_REJECTED, $outcome->reason);

        return $this->error('some error');
    }

    /** Our own failure: the gateway must deliver again, and no invalid-attempt limit is spent on it. */
    private function retryLater(FluteRequest $request, string $gateway, ?Throwable $e): Response
    {
        logs()->error('payments.webhook.retry', ['gateway' => $gateway, 'error' => $e?->getMessage()]);
        $this->journalLegacy(payments(), $request, $gateway, PaymentWebhookEvent::STATE_FAILED, 'internal_error');

        return new Response('', 503, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }

    // A gateway that calls one path per method (`…/webhook/check`, `…/webhook/confirm`): the tail reaches the
    // driver as Notification::$action; only a gateway driver takes it.
    #[Post(
        '/api/payments/{gateway}/webhook/{action}',
        withoutMiddleware: ['csrf', 'maintenance'],
        where: [
            'action' => '[a-z0-9_-]{1,32}',
        ],
    )]
    public function webhookAction(FluteRequest $request, string $gateway, string $action): Response
    {
        $request->attributes->set(Notification::ACTION, $action);

        return $this->throughGatewayDriver(payments(), $request, $gateway) ?? new Response('', 404, [
            'Content-Type' => 'text/plain',
        ]);
    }

    /**
     * @param object $payments the payments() facade. Checked by type: a controller
     *                         test passes a double without a gateway registry, which
     *                         must stay on the legacy path.
     *
     * @return ?Response null when the gateway has no gateway driver (the legacy path answers)
     */
    private function throughGatewayDriver(object $payments, FluteRequest $request, string $gateway): ?Response
    {
        if (!$payments instanceof GatewayInitializer) {
            return null;
        }

        try {
            if ($payments->gateways()->native($gateway) === null) {
                return null;
            }
        } catch (LogicException $e) {
            // Two drivers claim the id: neither may take the money, and the gateway
            // must keep the notification for when the conflict is resolved.
            logs()->error('payments.webhook.driver_conflict', ['gateway' => $gateway, 'error' => $e->getMessage()]);

            return new Response('', 503, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
        }

        return app(GatewayIntake::class)->handle($gateway, $request, NotificationKind::Webhook);
    }

    /**
     * A trail row for a legacy notification, written only past the throttle so the journal cannot be flooded; the answer is unchanged.
     */
    private function journalLegacy(
        object $payments,
        FluteRequest $request,
        string $gateway,
        string $state,
        ?string $reason,
    ): void {
        // A controller test's double of payments() has no container behind it.
        if (!$payments instanceof GatewayInitializer) {
            return;
        }

        try {
            $row = PaymentGateway::findOne(['adapter' => $gateway]);

            if ($row instanceof PaymentGateway) {
                app(EventJournal::class)->note(
                    $gateway,
                    'legacy',
                    $state,
                    $reason,
                    NotificationMasker::forLegacy(
                        GatewayFactory::normalizeConfig($row->getSettings()),
                    )->snapshot(Notification::fromRequest($request, NotificationKind::Webhook)),
                );
            }
        } catch (Throwable $e) {
            logs()->error('payments.webhook.journal_failed', ['gateway' => $gateway, 'error' => $e::class]);
        }
    }

    protected function legacyBridge(): LegacyDriverBridge
    {
        return app(LegacyDriverBridge::class);
    }
}
