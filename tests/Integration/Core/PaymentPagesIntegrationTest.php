<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Controllers\PaymentStatusController;
use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Modules\Payments\Providers\PaymentServiceProvider;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\LoggerService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\ReturningNativeGateway;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * The payment routes end to end: start for each checkout kind, the payment page, and the protections the routes carry.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentPagesIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'FakeNative';
    private const SECRET = 'phpunit-s3cr3t/key+3';
    /** Shaped like a stablecoin ticker: four letters, not an ISO 4217 code. */
    private const TICKER = 'ZZZT';

    private string $email = '';

    private string $tx = '';

    private ReturningNativeGateway $driver;

    public function test_payment_webhooks_fail_closed_even_when_the_saved_config_does_not_list_them(): void
    {
        $app = $this->boot();

        self::assertSame(
            [],
            array_diff(PaymentServiceProvider::FAIL_CLOSED_ROUTES, $app->get(FailClosedRoutes::class)->all()),
            'the provider registers the money routes at boot',
        );

        // A site whose config file was saved before these routes existed.
        $app->get(ConfigurationService::class)->set('rate_limit.fail_closed.routes', ['login']);
        $app->get(ConfigurationService::class)->set('rate_limit.fail_closed.keys', []);

        foreach (['/api/payments/' . self::ADAPTER . '/webhook', '/api/lk/handle/' . self::ADAPTER] as $uri) {
            $request = FluteRequest::create($uri, 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
            $app->bind(FluteRequest::class, $request);

            $reached = false;
            $response = $this->limiterWithoutStorage()->handle($request, static function () use (&$reached): Response {
                $reached = true;

                return new Response('OK');
            });

            self::assertSame(503, $response->getStatusCode(), $uri);
            self::assertFalse($reached, $uri);
        }
    }

    public function test_payer_sent_back_with_a_post_reaches_the_driver_without_a_csrf_token(): void
    {
        $app = $this->boot('/lk/success');

        try {
            $user = $this->seed();
            $router = $app->get(RouterInterface::class);
            $router->registerAttributeRoutesFromClass(PaymentsViewController::class);

            $forged = $this->returnRequest($app, 'POST', ['tx' => $this->tx, 'amount' => '42.00', 'sign' => md5('x')]);
            self::assertSame(200, $router->dispatch($forged)->getStatusCode(), 'the payer still sees a page');
            self::assertSame(0.0, $this->balance($user->id));

            $signed = $this->returnRequest($app, 'POST', $this->signedParams('42.00'));
            $response = $router->dispatch($signed);

            self::assertSame(200, $response->getStatusCode(), 'not a 403 from the global CSRF gate');
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            self::assertSame(42.0, $this->balance($user->id));
            self::assertSame('return', $this->journal()[1]['origin']);

            // The gate itself is alive in this boot: another unsafe POST without a token is refused.
            $probe = FluteRequest::create('/api/search/csrf-gate-probe', 'POST', server: [
                'HTTP_ACCEPT' => 'application/json',
            ]);
            $app->bind(FluteRequest::class, $probe);
            self::assertSame(403, $router->dispatch($probe)->getStatusCode());
        } finally {
            $this->cleanup();
        }
    }

    public function test_get_notification_is_taken_at_both_addresses_only_from_a_driver_that_declares_it(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $router = $app->get(RouterInterface::class);
            $router->registerAttributeRoutesFromClass(PaymentsApiController::class);

            $get = function (string $uri) use ($app, $router): Response {
                $request = FluteRequest::create($uri, 'GET', $this->signedParams('42.00'), server: [
                    'HTTP_ACCEPT' => 'application/json',
                    'REMOTE_ADDR' => '198.51.100.20',
                ]);
                $app->bind(FluteRequest::class, $request);

                return $router->dispatch($request);
            };

            self::assertSame(405, $get('/api/payments/' . self::ADAPTER . '/webhook')->getStatusCode());
            self::assertSame(405, $get('/api/lk/handle/' . self::ADAPTER)->getStatusCode());
            self::assertSame(0.0, $this->balance($user->id));

            $this->driver->definition = $this->driver->definition()->acceptsGet();

            $taken = $get('/api/lk/handle/' . self::ADAPTER);
            self::assertSame([200, 'YES'], [$taken->getStatusCode(), $taken->getContent()]);
            self::assertStringContainsString('no-store', (string) $taken->headers->get('Cache-Control'));
            self::assertSame(42.0, $this->balance($user->id));

            $repeat = $get('/api/payments/' . self::ADAPTER . '/webhook');
            self::assertSame([200, 'YES'], [$repeat->getStatusCode(), $repeat->getContent()]);
            self::assertSame(42.0, $this->balance($user->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_gateway_claimed_by_two_drivers_starts_no_payment_and_says_so_readably(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, new ReturningNativeGateway());

            $page = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(400, $page->getStatusCode());
            self::assertStringContainsString((string) __('lk.pay.unavailable'), (string) $page->getContent());
            self::assertNull($this->driver->started);
        } finally {
            $this->cleanup();
        }
    }

    public function test_one_gateway_cannot_have_two_rows(): void
    {
        $this->boot();

        try {
            $this->seed();

            try {
                $this->gatewayRow('another-secret');
            } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                // the unique index may surface as an exception or as a refused save
            }

            self::assertCount(
                1,
                db()->select()->from('payment_gateways')->where('adapter', self::ADAPTER)->run()->fetchAll(),
                'a webhook can never be verified with the settings of a twin row',
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_declined_payments_never_count_as_invalid_notifications(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $intake = $app->get(GatewayIntake::class);
            $n = 0;
            $this->driver->parser = function () use (&$n): GatewayEvent {
                return GatewayEvent::failed($this->tx, 'declined', 'evt_declined_' . ++$n);
            };

            // Well above the invalid-attempt bucket (25).
            for ($i = 0; $i < 30; $i++) {
                $declined = $intake->handle(
                    self::ADAPTER,
                    $this->webhook($this->signedParams('42.00')),
                    NotificationKind::Webhook,
                );
                self::assertSame(200, $declined->getStatusCode());
            }

            $forged = $intake->handle(
                self::ADAPTER,
                $this->webhook(['tx' => $this->tx, 'amount' => '42.00', 'sign' => md5('forged')]),
                NotificationKind::Webhook,
            );
            self::assertSame(400, $forged->getStatusCode(), 'the bucket is untouched: a refusal, not 429');

            $this->driver->parser = null;
            $paid = $intake->handle(
                self::ADAPTER,
                $this->webhook($this->signedParams('42.00')),
                NotificationKind::Webhook,
            );

            self::assertSame(200, $paid->getStatusCode());
            self::assertSame(42.0, $this->balance($user->id), 'a failed invoice the gateway reports paid is credited');
        } finally {
            $this->cleanup();
        }
    }

    public function test_refused_amount_does_not_poison_the_next_delivery_in_the_same_process(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $intake = $app->get(GatewayIntake::class);
            // The invoice entity sits in the ORM heap from here on, as in a long-running worker.
            self::assertInstanceOf(PaymentInvoice::class, PaymentInvoice::findOne(['transactionId' => $this->tx]));

            $low = $intake->handle(
                self::ADAPTER,
                $this->webhook($this->signedParams('1.00')),
                NotificationKind::Webhook,
            );
            self::assertSame(400, $low->getStatusCode());
            self::assertSame(0, (int) $this->invoice()['is_paid']);
            self::assertSame('created', $this->invoice()['status']);

            $full = $intake->handle(
                self::ADAPTER,
                $this->webhook($this->signedParams('42.00')),
                NotificationKind::Webhook,
            );
            self::assertSame(200, $full->getStatusCode());
            self::assertSame(42.0, $this->balance($user->id));
            self::assertCount(
                1,
                db()->select()->from('balance_histories')->where('user_id', $user->id)->run()->fetchAll(),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_redirect_checkout_sends_the_payer_to_the_gateway_and_marks_the_invoice_pending(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): Checkout => Checkout::redirect(
                'https://pay.example.test/o/1',
            )->externalId('pi_77');

            $response = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(302, $response->getStatusCode());
            self::assertSame('https://pay.example.test/o/1', $response->headers->get('Location'));
            self::assertSame(['pending', 'pi_77'], [$this->invoice()['status'], $this->invoice()['external_id']]);
        } finally {
            $this->cleanup();
        }
    }

    public function test_invoice_of_a_method_turned_off_reads_as_gone_and_offers_a_new_top_up(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $row = PaymentGatewayEntity::findOne(['adapter' => self::ADAPTER]);
            $row->enabled = false;
            $row->save();

            $response = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(410, $response->getStatusCode());
            self::assertStringContainsString(e(__('lk.status.gone_title')), (string) $response->getContent());
            self::assertNull($this->driver->started, 'the switched-off driver is not asked');
        } finally {
            $this->cleanup();
        }
    }

    public function test_get_form_checkout_becomes_a_redirect_with_the_fields_before_the_fragment(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): Checkout => Checkout::form(
                'https://pay.example.test/pay?shop=7#card',
                ['sum' => '42.00', 'note' => 'a b&c'],
                'GET',
            );

            $response = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(302, $response->getStatusCode());
            self::assertSame(
                'https://pay.example.test/pay?shop=7&sum=42.00&note=a+b%26c#card',
                $response->headers->get('Location'),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_post_form_checkout_is_an_auto_submitted_form_with_escaped_fields(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): Checkout => Checkout::form('https://pay.example.test/pay', [
                'desc' => '"><script>alert(1)</script>',
            ]);

            $response = ( new PaymentsViewController() )->processPayment($this->tx);
            $html = (string) $response->getContent();

            self::assertStringContainsString('action="https://pay.example.test/pay"', $html);
            self::assertStringContainsString(
                "form-action 'self' https://pay.example.test;",
                (string) $response->headers->get('Content-Security-Policy'),
            );
            self::assertStringNotContainsString('<script>alert(1)</script>', $html);
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        } finally {
            $this->cleanup();
        }
    }

    public function test_instructions_page_escapes_what_the_gateway_says_and_draws_only_an_inline_qr_image(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $controller = new PaymentsViewController();
            $png = 'data:image/png;base64,iVBORw0KGgo=';

            $this->driver->starter = static fn(): Checkout => Checkout::instructions(
                [['label' => '<b>IBAN</b>', 'value' => '<script>alert("x")</script>']],
                $png,
                new DateTimeImmutable('2031-05-04 10:20:00'),
            );
            $html = $this->render($controller->processPayment($this->tx));

            self::assertStringContainsString('<img src="' . $png . '"', $html);
            self::assertStringContainsString('&lt;b&gt;IBAN&lt;/b&gt;', $html);
            self::assertStringNotContainsString('<script>alert("x")</script>', $html);
            self::assertStringContainsString('04.05.2031 10:20', $html);

            foreach (['https://evil.example.test/track.png', 'javascript:alert(1)', '00020101021226<x>'] as $payload) {
                $this->driver->starter = static fn(): Checkout => Checkout::instructions([], $payload);
                $html = $this->render($controller->processPayment($this->tx));

                self::assertStringNotContainsString('<img src="' . $payload, $html, 'no request leaves the page');
                self::assertStringContainsString(e($payload), $html, 'the payload is shown as text');
            }
        } finally {
            $this->cleanup();
        }
    }

    public function test_iframe_checkout_embeds_the_widget_with_an_escaped_address(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): Checkout => Checkout::iframe('https://w.example.test/?a=1&b="2"');

            $html = $this->render(( new PaymentsViewController() )->processPayment($this->tx));

            self::assertStringContainsString('<iframe src="https://w.example.test/?a=1&amp;b=&quot;2&quot;"', $html);
        } finally {
            $this->cleanup();
        }
    }

    public function test_script_checkout_runs_only_the_gateway_library_and_our_nonce_script(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): Checkout => Checkout::script(
                'https://pay.example.test/lib/api.js',
                'gw.pay',
                ['order' => '</script><script>alert(1)</script>', 'auth' => ['token' => 't']],
            );

            $response = ( new PaymentsViewController() )->processPayment($this->tx);
            self::assertInstanceOf(Response::class, $response);
            $html = (string) $response->getContent();
            $policy = (string) $response->headers->get('Content-Security-Policy');

            preg_match('/nonce="([^"]+)"/', $html, $nonce);
            self::assertStringContainsString("script-src 'nonce-{$nonce[1]}' https://pay.example.test;", $policy);
            self::assertStringContainsString("default-src 'none'", $policy);
            self::assertStringNotContainsString('unsafe-inline', explode('style-src', $policy)[0]);
            self::assertStringContainsString('<script src="https://pay.example.test/lib/api.js"', $html);
            self::assertStringNotContainsString(
                '</script><script>alert(1)',
                $html,
                'the argument cannot close the tag',
            );
            self::assertStringContainsString('"call":"gw.pay"', $html);
            self::assertSame(1, substr_count($html, '<script nonce='));
        } finally {
            $this->cleanup();
        }

        $this->expectException(\InvalidArgumentException::class);
        Checkout::script('https://pay.example.test/a.js', 'alert(1)//', []);
    }

    public function test_widget_frame_runs_only_the_gateway_origins_and_our_nonce_scripts(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->openAsWidget(true);
            $this->submit($app, ['widget' => '1'], 'GET');

            $response = ( new PaymentsViewController() )->processPayment($this->tx);
            self::assertInstanceOf(Response::class, $response);
            $html = (string) $response->getContent();
            $policy = (string) $response->headers->get('Content-Security-Policy');

            self::assertTrue($this->driver->started?->widget, 'the driver was asked for its widget');
            preg_match('/nonce="([^"]+)"/', $html, $nonce);
            self::assertStringContainsString(
                "script-src 'nonce-{$nonce[1]}' https://widget.example.test https://api.example.test;",
                $policy,
            );
            self::assertStringContainsString("frame-ancestors 'self'", $policy, 'only our own window frames it');
            self::assertSame(
                'payment=(self "https://widget.example.test" "https://api.example.test")',
                $response->headers->get('Permissions-Policy'),
                'Apple / Google Pay only for the gateway frames',
            );
            self::assertStringNotContainsString('unsafe-inline', explode('style-src', $policy)[0]);
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            self::assertSame(3, substr_count($html, '<script nonce='));
            self::assertStringNotContainsString(
                '</script><script>alert(1)',
                $html,
                'neither config nor glue closes a tag',
            );
            self::assertStringContainsString('"src":"https://widget.example.test/v1/w.js"', $html);
            self::assertSame('pending', $this->invoice()['status']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_widget_frame_falls_back_to_the_page_unless_the_owner_chose_the_widget(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->openAsWidget(false);
            $this->submit($app, ['widget' => '1'], 'GET');

            $response = ( new PaymentsViewController() )->processPayment($this->tx);
            self::assertInstanceOf(Response::class, $response);
            self::assertStringContainsString('FluteWidget.ui.failed()', (string) $response->getContent());
            self::assertNull($this->driver->started, 'no payment is started for a frame that cannot show it');

            // Without the frame flag the ordinary page starts, even when the widget is chosen.
            $this->openAsWidget(true);
            $this->submit($app, [], 'GET');
            $page = ( new PaymentsViewController() )->processPayment($this->tx);
            self::assertSame(302, $page->getStatusCode());
            self::assertFalse($this->driver->started?->widget);
        } finally {
            $this->cleanup();
        }
    }

    public function test_status_tells_only_the_owner_whether_the_invoice_is_paid_and_writes_nothing(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $status = static fn(string $tx): Response => ( new PaymentStatusController() )->show($tx);

            $before = $this->invoice();
            $answer = $status($this->tx);
            self::assertSame(200, $answer->getStatusCode());
            self::assertSame(
                ['paid' => false, 'status' => 'created'],
                json_decode((string) $answer->getContent(), true),
            );
            self::assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
            self::assertSame($before, $this->invoice(), 'asking moves nothing');

            payments()->processor()->setInvoiceAsPaidManually($this->tx);
            self::assertTrue(json_decode((string) $status($this->tx)->getContent(), true)['paid']);

            $stranger = new User();
            $stranger->id = PHP_INT_MAX;
            $stranger->name = 'stranger';
            user()->setCurrentUser($stranger);
            self::assertSame(404, $status($this->tx)->getStatusCode(), 'a stranger learns nothing');
        } finally {
            $this->cleanup();
        }
    }

    public function test_payer_fields_are_asked_first_and_a_secret_or_a_rejected_value_never_comes_back(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->definition = $this->driver->definition()->payerFields(
                Field::text('phone')->required(),
                Field::secret('pin'),
                Field::number('installments'),
                Field::toggle('save_card')->default(true),
                Field::select('bank', ['a' => 'Bank A', 'b' => 'Bank B']),
            );
            $controller = new PaymentsViewController();

            $page = $controller->processPayment($this->tx);
            $form = $this->render($page);

            self::assertStringContainsString(
                "form-action 'self' https:;",
                (string) $page->headers->get('Content-Security-Policy'),
                'the payer form goes on to a gateway known only after it is sent',
            );
            self::assertNull($this->driver->started, 'nothing starts until the payer answered');
            self::assertMatchesRegularExpression('/name="pin"[^>]*type="password"[^>]*value=""/s', $form);
            self::assertMatchesRegularExpression('/name="installments"[^>]*type="number"/s', $form);
            self::assertMatchesRegularExpression('/type="checkbox"[^>]*name="save_card"[^>]*checked/s', $form);
            self::assertStringContainsString('<input type="hidden" name="save_card" value="0"', $form);
            self::assertStringContainsString("name='x-csrf-token'", $form, 'the form posts to a CSRF-guarded route');

            $this->submit($app, [
                'phone' => ['x'],
                'pin' => 'my-pin-1234',
                'installments' => '"><script>alert(1)</script>',
                'save_card' => '0',
                'bank' => 'c',
            ]);
            $again = $this->render($controller->processPayment($this->tx));

            self::assertNull($this->driver->started);
            self::assertStringNotContainsString('my-pin-1234', $again);
            self::assertStringNotContainsString('<script>alert(1)</script>', $again);
            self::assertStringNotContainsString('alert(1)', $again, 'a rejected value is not echoed at all');
            self::assertSame(3, substr_count($again, 'class="lk-note"'), 'phone, installments and bank are flagged');
            self::assertDoesNotMatchRegularExpression('/type="checkbox"[^>]*name="save_card"[^>]*checked/s', $again);

            $this->submit($app, [
                'phone' => '+10000000000',
                'pin' => 'my-pin-1234',
                'installments' => '3',
                'bank' => 'b',
            ]);
            $response = $controller->processPayment($this->tx);

            self::assertSame(302, $response->getStatusCode());
            self::assertSame(
                ['phone' => '+10000000000', 'pin' => 'my-pin-1234', 'installments' => '3', 'bank' => 'b'],
                $this->driver->started?->payer,
            );
        } finally {
            $this->cleanup();
        }
    }

    /** @return iterable<string, array{0: bool}> */
    public static function refusals(): iterable
    {
        yield 'gateway refuses, the payer may read why' => [true];
        yield 'driver crashes with a key in its message' => [false];
    }

    #[DataProvider('refusals')]
    public function test_failed_start_tells_the_payer_only_what_is_meant_for_them(bool $readable): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed());
            $this->driver->starter = static fn(): never => $readable
                ? throw new GatewayException('Card declined, try another one')
                : throw new RuntimeException('cURL error 28 for https://api.gw.test/?key=live_sk_123');

            $logged = new TestHandler();
            app(LoggerService::class)->getLogger('flute')->pushHandler($logged);

            $response = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(400, $response->getStatusCode());
            self::assertSame($readable, str_contains((string) $response->getContent(), 'Card declined'));
            self::assertStringNotContainsString('live_sk_123', (string) json_encode($logged->getRecords()));
            self::assertSame(
                'created',
                $this->invoice()['status'],
                'the invoice is not pending at a gateway that refused it',
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_site_currency_a_gateway_cannot_be_told_is_a_readable_refusal(): void
    {
        $app = $this->boot('/payment/x', 'GET');

        try {
            $this->actAs($app, $this->seed(self::TICKER));

            $response = ( new PaymentsViewController() )->processPayment($this->tx);

            self::assertSame(400, $response->getStatusCode());
            self::assertStringContainsString(self::TICKER, (string) $response->getContent());
            self::assertStringNotContainsString(__('def.unknown_error'), (string) $response->getContent());
            self::assertNull($this->driver->started);
        } finally {
            $this->cleanup();
        }
    }

    private function boot(?string $uri = null, string $method = 'POST'): App
    {
        $app = $this->bootApp($uri ?? '/api/payments/' . self::ADAPTER . '/webhook', $method);
        $app->get(DatabaseConnection::class)->getOrm();

        $this->driver = new ReturningNativeGateway();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->email = 'phpunit_pages_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_pages_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(?string $currencyCode = null): User
    {
        $user = new User();
        $user->name = 'PHPUnit Pages';
        $user->email = $this->email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $this->gatewayRow(self::SECRET);

        $currency = null;
        if ($currencyCode !== null) {
            $currency = new Currency();
            $currency->code = $currencyCode;
            $currency->minimum_value = 1.0;
            $currency->exchange_rate = 1.0;
            $currency->save();
        }

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = self::ADAPTER;
        $invoice->transactionId = $this->tx;
        $invoice->amount = 42.0;
        $invoice->originalAmount = 42.0;
        $invoice->promoCode = null;
        $invoice->currency = $currency;
        $invoice->isPaid = false;
        $invoice->save();

        return $user;
    }

    private function openAsWidget(bool $chosen): void
    {
        $this->driver->definition = GatewayDefinition::make(self::ADAPTER)
            ->fields(Field::secret('secret'))
            ->ack('YES')
            ->widget();
        $this->driver->started = null;
        $this->driver->starter = static fn(PaymentRequest $payment): Checkout => $payment->widget
            ? Checkout::widget(
                'https://widget.example.test/v1/w.js',
                'FluteWidget.start = function (c, ui) { ui.ready(); }; // </script><script>alert(1)',
                ['token' => 'ct_1', 'note' => '</script><script>alert(1)</script>'],
                ['https://api.example.test/v2'],
            )->externalId('w_1')
            : Checkout::redirect('https://pay.example.test/o/1');

        $row = PaymentGatewayEntity::findOne(['adapter' => self::ADAPTER]);
        $row->setSettings(['secret' => self::SECRET, 'checkoutMode' => $chosen ? 'widget' : 'page']);
        $row->save();
    }

    private function gatewayRow(string $secret): void
    {
        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Native ' . bin2hex(random_bytes(4));
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings(['secret' => $secret]);
        $gateway->save();
    }

    private function actAs(App $app, User $user): void
    {
        user()->setCurrentUser($user);
        $this->submit($app, [], 'GET');
    }

    /** @param array<string, mixed> $fields */
    private function submit(App $app, array $fields, string $method = 'POST'): void
    {
        $request = FluteRequest::create('/payment/' . $this->tx, $method, $fields, server: [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $request);
        $app->get(RequestStack::class)->push($request);
    }

    /** @param array<string, string> $params */
    private function returnRequest(App $app, string $method, array $params): FluteRequest
    {
        $request = FluteRequest::create('/lk/success?invoice=' . $this->tx, $method, $params, server: [
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $request);
        $app->get(RequestStack::class)->push($request);

        return $request;
    }

    /** @param array<string, string> $params */
    private function webhook(array $params): FluteRequest
    {
        return FluteRequest::create('/api/payments/' . self::ADAPTER . '/webhook', 'POST', $params, server: [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
    }

    /** @return array<string, string> */
    private function signedParams(string $amount): array
    {
        return [
            'tx' => $this->tx,
            'amount' => $amount,
            'sign' => ReturningNativeGateway::sign($this->tx, $amount, self::SECRET),
        ];
    }

    private function render(mixed $result): string
    {
        return $result instanceof Response ? (string) $result->getContent() : (string) $result->render();
    }

    private function limiterWithoutStorage(): RateLimiterMiddleware
    {
        return new RateLimiterMiddleware(new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 60,
            'interval' => '1 minute',
        ], new InMemoryStorage()));
    }

    /** @return list<array<string, mixed>> */
    private function journal(): array
    {
        return db()
            ->select()
            ->from('payment_webhook_events')
            ->where('gateway', self::ADAPTER)
            ->orderBy('id')
            ->run()
            ->fetchAll();
    }

    /** @return array<string, mixed> */
    private function invoice(): array
    {
        return db()->select()->from('payment_invoices')->where('transaction_id', $this->tx)->run()->fetch();
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    private function cleanup(): void
    {
        GatewaySandbox::refillInvalidAttempts(self::ADAPTER, '198.51.100.20');
        db()->delete('payment_webhook_events')->where('gateway', self::ADAPTER)->run();

        foreach (AuditLog::query()->where(['entityId' => $this->tx])->fetchAll() as $entry) {
            $entry->delete();
        }

        $userId = db()->select('id')->from('users')->where('email', $this->email)->run()->fetchColumn();
        if ($userId !== false && $userId !== null) {
            db()
                ->delete('balance_histories')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('notifications')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('payment_invoices')
                ->where('user_id', (int) $userId)
                ->run();
        }

        db()->delete('payment_invoices')->where('transaction_id', $this->tx)->run();
        db()->delete('payment_gateways')->where('adapter', self::ADAPTER)->run();
        db()->delete('currencies')->where('code', self::TICKER)->run();

        if ($userId !== false && $userId !== null) {
            db()
                ->delete('users')
                ->where('id', (int) $userId)
                ->run();
        }
    }
}
