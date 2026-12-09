<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\ScriptCheckoutPage;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Modules\Payments\Processors\GatewayCompletionResolver;
use Flute\Core\Modules\Payments\Processors\RedirectResponder;
use Flute\Core\Modules\Payments\Recipients\GuestInvoices;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Review\TransferReviews;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Illuminate\View\View;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentsViewController extends BaseController
{
    // A full page when opened directly (a bookmark, a shared link) even under lk.only_modal, like /login.
    // No 'auth': guests reach it when guest top-up is on; they are sent to login otherwise.
    #[Get('/lk', name: 'lk', middleware: 'site_mode:balance')]
    public function index(FluteRequest $fluteRequest): Response|string
    {
        if (!user()->isLoggedIn() && !app(PaymentRecipients::class)->guestEnabled()) {
            return $fluteRequest->isOnlyHtmx()
                ? new HtmxClientRedirectResponse(route('login'))
                : $this->errors()->unauthorized();
        }

        $isModal = $fluteRequest->isOnlyHtmx() && config('lk.only_modal');

        return view('flute::pages.lk.index', [
            'isModal' => $isModal,
        ])->fragmentIf($isModal, 'lk-card');
    }

    // Guests may open their own session invoices when guest top-up is on;
    // canOpen() is the ownership gate.
    // POST carries the payer fields a gateway driver asks for (global csrf applies).
    #[Get('/payment/{transaction}', middleware: 'site_mode:balance')]
    #[Post('/payment/{transaction}', middleware: ['site_mode:balance', 'throttle:ip,20,60'])]
    public function processPayment(string $transaction): Response
    {
        $page = $this->payment($transaction);

        return $page instanceof View ? response()->make($page->render(), 200, [
                'Content-Security-Policy' => HeadersListener::policy('https:'),
            ]) : $page;
    }

    private function payment(string $transaction): Response|View
    {
        $invoice = PaymentInvoice::findOne(['transactionId' => $transaction]);

        if (!$invoice) {
            return $this->errors()->notFound("Invoice wasn't found");
        }

        if (!self::canOpen($invoice)) {
            return user()->isLoggedIn() ? $this->errors()->forbidden('Access denied') : $this->errors()->unauthorized();
        }

        if ($invoice->isPaid) {
            // A transfer staff confirmed: the payer comes back to this page and finds the result.
            return app(TransferReviews::class)->reviewed($invoice->gateway)
                ? response()->redirect(url('/lk/success', ['invoice' => $invoice->transactionId])->get())
                : $this->errors()->forbidden('Invoice already paid');
        }

        $gateway = PaymentGateway::findOne(['adapter' => $invoice->gateway]);

        if ($gateway === null) {
            return $this->gone($invoice, $invoice->gateway);
        }

        // A transfer waiting for staff, or refused by them: the page says so instead of showing the details again.
        if (
            in_array($invoice->status, [InvoiceStates::REVIEW, InvoiceStates::DECIDING, InvoiceStates::FAILED], true)
            && app(TransferReviews::class)->reviewed($invoice->gateway)
        ) {
            return view('flute::pages.lk.pay', ['invoice' => $invoice, 'gateway' => $gateway, 'checkout' => null]);
        }

        if ($gateway->enabled === false) {
            return $this->gone($invoice, $gateway);
        }

        try {
            if ($this->hasGatewayDriver(payments(), $invoice->gateway)) {
                return $this->startCheckout($invoice, $gateway);
            }

            return payments()->processor()->processPayment($invoice, $gateway);
        } catch (PaymentException $e) {
            // The gateway's own text is meant for the payer; one that wraps a setup failure is not.
            return $this->stopped($invoice, $gateway, $e->getPrevious() === null ? $e->getMessage() : null);
        } catch (LogicException $e) {
            // Two drivers claim the gateway: a setup fault, not the payer's.
            logs()->error('payments.process.gateway_conflict', ['gateway' => $invoice->gateway]);

            return $this->stopped($invoice, $gateway);
        } catch (Throwable $e) {
            // Internal failures must not reach the customer; log only the class, a gateway message may quote a key in a URL.
            logs()->error('payments.process.failed', [
                'transaction' => $transaction,
                'gateway' => $invoice->gateway,
                'error' => $e::class,
            ]);

            return $this->stopped($invoice, $gateway, is_debug() ? $e->getMessage() : null);
        }
    }

    // Read-only page; a gateway may send the payer here with a POST and no CSRF token.
    #[Get('/lk/fail', middleware: 'site_mode:balance')]
    #[Post('/lk/fail', middleware: 'site_mode:balance', withoutMiddleware: ['csrf', 'maintenance'])]
    #[Get('/ik/fail', middleware: 'site_mode:balance')]
    #[Post('/ik/fail', middleware: 'site_mode:balance', withoutMiddleware: ['csrf', 'maintenance'])]
    public function paymentFail(FluteRequest $request): View
    {
        return view('flute::pages.lk.fail', $this->statusData($request));
    }

    // A gateway that sends the payer back with a POST carries no CSRF token of ours.
    // Nothing here trusts the request: money moves only after the driver verifies it.
    #[Get('/lk/success', middleware: 'site_mode:balance')]
    #[Post('/lk/success', middleware: 'site_mode:balance', withoutMiddleware: ['csrf', 'maintenance'])]
    #[Get('/ik/success', middleware: 'site_mode:balance')]
    #[Post('/ik/success', middleware: 'site_mode:balance', withoutMiddleware: ['csrf', 'maintenance'])]
    public function paymentSuccess(FluteRequest $request): Response|View
    {
        $notified = $this->handleGatewayReturn($request);

        if (!$notified && $request->isMethod('POST')) {
            $this->tryHandlePostbackFromSuccess($request);
        }

        $view = view('flute::pages.lk.success', $this->statusData($request));

        // The request was a gateway notification: no browser or proxy may replay it from a cache.
        return $notified ? response()->make($view->render(), 200, ['Cache-Control' => 'no-store']) : $view;
    }

    /**
     * Start the payment through a gateway driver: ask for the payer fields it
     * declares, then turn its checkout into a redirect, an auto-submitted form or
     * the payment page.
     *
     * @throws PaymentException
     */
    private function startCheckout(PaymentInvoice $invoice, PaymentGateway $gateway): Response|View
    {
        $checkout = app(GatewayCheckout::class);
        $fields = $checkout->payerFields($gateway->adapter);
        $prefilled = $fields !== [] ? $checkout->prefilled($invoice, $gateway->adapter) : [];
        $payer = ['values' => $prefilled, 'errors' => []];
        // Our widget frame: whatever cannot be a widget sends the payer to the ordinary page instead.
        $widget = request()->isMethod('GET') && request()->query->getBoolean('widget');

        if (
            $widget
            && (
                $fields !== []
                && $checkout->mustAsk($gateway->adapter, $prefilled)
                || !$checkout->opensWidget($gateway)
            )
        ) {
            return ScriptCheckoutPage::fallback(__('lk.pay.opening'));
        }

        if ($fields !== [] && ( request()->isMethod('POST') || $checkout->mustAsk($gateway->adapter, $prefilled) )) {
            $submitted = request()->isMethod('POST');
            $payer = $submitted
                ? $checkout->validatePayer($gateway->adapter, (array) request()->request->all())
                : $payer;

            if (!$submitted || $payer['errors'] !== []) {
                return view('flute::pages.lk.pay', [
                    'invoice' => $invoice,
                    'gateway' => $gateway,
                    'payerFields' => $fields,
                    'payer' => $payer,
                    'checkout' => null,
                ]);
            }
        }

        $result = $checkout->start($invoice, $gateway, $payer['values'], $widget);

        if ($widget) {
            return $result->kind === Checkout::WIDGET
                ? ScriptCheckoutPage::widget($result, __('lk.pay.opening'))
                : ScriptCheckoutPage::fallback(__('lk.pay.opening'));
        }

        if ($result->kind === Checkout::REDIRECT) {
            return response()->redirect((string) $result->url);
        }

        if ($result->kind === Checkout::FORM && $result->method === 'GET') {
            return response()->redirect($result->getFormUrl());
        }

        if ($result->kind === Checkout::FORM) {
            return response()->make(
                ( new RedirectResponder() )->buildAutoSubmitForm((string) $result->url, $result->fields),
                200,
                ['Content-Security-Policy' => HeadersListener::policy((string) $result->url)],
            );
        }

        if ($result->kind === Checkout::SCRIPT) {
            return ScriptCheckoutPage::response($result, __('lk.pay.opening'), url('/lk')->get());
        }

        return view('flute::pages.lk.pay', [
            'invoice' => $invoice,
            'gateway' => $gateway,
            'payerFields' => [],
            'payer' => $payer,
            'checkout' => $result,
        ]);
    }

    /**
     * A gateway driver that verifies the return itself gets the request as a notification, on the same path as its webhook.
     *
     * @return bool true when a gateway driver owns this invoice (the legacy postback is skipped)
     */
    private function handleGatewayReturn(FluteRequest $request): bool
    {
        $transaction = (string) $request->query->get('invoice', '');
        $invoice = $transaction !== '' ? PaymentInvoice::findOne(['transactionId' => $transaction]) : null;

        if (!$invoice instanceof PaymentInvoice) {
            return false;
        }

        try {
            if (!$this->hasGatewayDriver(payments(), $invoice->gateway)) {
                return false;
            }
        } catch (LogicException $e) {
            // Two drivers claim the gateway: neither path may take this return.
            logs()->error('payments.return.driver_conflict', ['gateway' => $invoice->gateway]);

            return true;
        }

        if (!$invoice->isPaid) {
            app(GatewayIntake::class)->handle($invoice->gateway, $request, NotificationKind::Return);
        }

        return true;
    }

    /** @param object $payments the payments() facade; a test double of it has no gateway registry */
    private function hasGatewayDriver(object $payments, string $gateway): bool
    {
        return $payments instanceof GatewayInitializer && $payments->gateways()->native($gateway) !== null;
    }

    /** The credited user, the payer, or the guest session that created the invoice. */
    public static function canOpen(PaymentInvoice $invoice): bool
    {
        if (user()->isLoggedIn()) {
            $me = user()->id;
            if ($invoice->user->id === $me || $invoice->payer?->id === $me) {
                return true;
            }
        }

        return $invoice->payer === null && GuestInvoices::owns($invoice->transactionId);
    }

    /** The method this invoice was made for is gone or off: say so and offer a new top-up instead of a raw 400. */
    /** The payment could not be started: the payer stays on the site's page with a way to pick another method. */
    private function stopped(PaymentInvoice $invoice, PaymentGateway $gateway, ?string $said = null): Response
    {
        return response()->make(
            view('flute::pages.lk.fail', [
                'invoice' => $invoice,
                ...self::gatewayView($gateway),
                'desc' => $said ?? __('lk.pay.unavailable'),
                'retry' => __('lk.status.gone_retry'),
            ])->render(),
            400,
        );
    }

    private function gone(PaymentInvoice $invoice, PaymentGateway|string $gateway): Response
    {
        return response()->make(
            view('flute::pages.lk.fail', [
                'invoice' => $invoice,
                ...self::gatewayView($gateway),
                'title' => __('lk.status.gone_title'),
                'desc' => __('lk.status.gone_desc'),
                'retry' => __('lk.status.gone_retry'),
            ])->render(),
            410,
        );
    }

    /**
     * Read-only lookup for the status pages: the invoice named by ?invoice= or the
     * latest one from the last two hours — among the user's own (credited or
     * paid) invoices, or a guest's session invoices.
     *
     * @return array{invoice: ?PaymentInvoice, gatewayName: ?string, gatewayLogo?: ?string}
     */
    private function statusData(FluteRequest $request): array
    {
        $query = PaymentInvoice::query()->load(['currency', 'user']);

        if (user()->isLoggedIn()) {
            $me = user()->id;
            $query->where(static function ($q) use ($me): void {
                $q->where('user_id', '=', $me)->orWhere('payer_id', '=', $me);
            });
        } else {
            $guestIds = GuestInvoices::all();
            if ($guestIds === []) {
                return ['invoice' => null, 'gatewayName' => null];
            }

            $query->where('transactionId', 'in', new Parameter($guestIds))->where('payer_id', null);
        }

        $transaction = (string) $request->query->get('invoice', '');

        $invoice = $transaction !== ''
            ? $query->where('transactionId', $transaction)->fetchOne()
            : $query
                ->where('createdAt', '>=', ElapsedTime::shift(new DateTimeImmutable(), -7200))
                ->orderBy('id', 'DESC')
                ->fetchOne();

        if (!$invoice instanceof PaymentInvoice) {
            return ['invoice' => null, 'gatewayName' => null];
        }

        return ['invoice' => $invoice, ...self::gatewayView(PaymentGateway::findOne(['adapter' => $invoice->gateway])
            ?? $invoice->gateway)];
    }

    /**
     * A removed gateway is known only by its adapter id: the name stays, the logo goes.
     *
     * @return array{gatewayName: string, gatewayLogo: ?string}
     */
    private static function gatewayView(PaymentGateway|string $gateway): array
    {
        return (
            $gateway instanceof PaymentGateway
                ? ['gatewayName' => $gateway->name, 'gatewayLogo' => app(GatewayRegistry::class)->imageUrl($gateway)]
                : ['gatewayName' => $gateway, 'gatewayLogo' => null]
        );
    }

    /**
     * Some gateways post the result to the return URL: the payload is untrusted and only finds the invoice; the driver's check decides any credit.
     */
    private function tryHandlePostbackFromSuccess(FluteRequest $request): void
    {
        $payload = (array) $request->input();

        $statusKeys = ['Status', 'status', 'payment_status', 'paymentStatus'];
        $hasStatus = false;
        foreach ($statusKeys as $statusKey) {
            if (array_key_exists($statusKey, $payload)) {
                $hasStatus = true;

                break;
            }
        }

        if (!$hasStatus) {
            return;
        }

        $transactionId = ( new GatewayCompletionResolver() )->resolveTransactionId($payload);

        if ($transactionId === '') {
            logs()->debug('payments.success.postback.transaction_not_found', [
                'keys' => array_keys($payload),
            ]);

            return;
        }

        $invoice = PaymentInvoice::findOne(['transactionId' => $transactionId]);
        if (!$invoice) {
            logs()->warning('payments.success.postback.invoice_not_found', [
                'transaction_id' => $transactionId,
            ]);

            return;
        }

        if ($invoice->isPaid) {
            return;
        }

        // This address takes a POST without a CSRF token, so anyone can make the driver verify
        // a request: bound how often one address may.
        try {
            $this->throttle('payments.return');
        } catch (TooManyRequestsException) {
            return;
        }

        try {
            payments()->processor()->handlePayment($invoice->gateway);
        } catch (InvoiceAlreadyPaidException) {
            return;
        } catch (Throwable $e) {
            logs()->warning('payments.success.postback.handle_failed', [
                'transaction_id' => $transactionId,
                'gateway' => $invoice->gateway,
                'error' => $e::class,
            ]);
        }
    }
}
