<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Processors\InvoiceCreator;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** The notification journal against the real database: an event applies once however often it arrives, and our own failure asks the gateway to retry. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentWebhookEventIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'FakeNative';
    private const OTHER = 'PHPUnitOtherGw';
    private const SECRET = 'phpunit-s3cr3t/key+1';

    private string $email = '';

    private string $tx = '';

    private FakeNativeGateway $driver;

    public function test_repeat_of_a_processed_event_is_acknowledged_without_reaching_the_credit_path(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $this->driver->parser = fn(): GatewayEvent => GatewayEvent::paid($this->tx, '42.00', 'evt_1');

            $first = $this->deliver($app, $this->signed('42.00'));
            $second = $this->deliver($app, $this->signed('42.00'));

            self::assertSame([200, 'YES'], [$first->getStatusCode(), $first->getContent()]);
            self::assertSame([200, 'YES'], [$second->getStatusCode(), $second->getContent()]);
            $this->assertCredited($user->id, 42.0);

            $rows = $this->journal();
            self::assertCount(1, $rows);
            self::assertSame('processed', $rows[0]['state']);
            self::assertSame(2, (int) $rows[0]['attempts']);
            self::assertSame('evt_1', $rows[0]['event_id']);
            self::assertSame(['paid', $this->tx, 4200], [
                $rows[0]['type'],
                $rows[0]['transaction_id'],
                (int) $rows[0]['amount_minor'],
            ]);
            self::assertNull($rows[0]['reason'], 'the credit path would have answered "already_paid"');
            self::assertSame('paid', $this->invoice()['status']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_simultaneous_deliveries_of_one_event_credit_once(): void
    {
        $this->boot();

        try {
            $user = $this->seed();

            $out = $this->race(2);

            self::assertSame(['200:YES', '200:YES'], $out);
            $this->assertCredited($user->id, 42.0);

            $rows = $this->journal();
            self::assertCount(1, $rows, 'the unique key lets one delivery claim the event');
            self::assertSame(2, (int) $rows[0]['attempts']);
            self::assertSame('processed', $rows[0]['state']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_repeated_failed_notification_is_announced_once_and_a_later_payment_is_still_credited(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $this->driver->parser = fn(): GatewayEvent => GatewayEvent::failed($this->tx, 'declined');

            $announced = 0;
            $app->get(EventDispatcher::class)->addListener(PaymentFailedEvent::NAME, static function () use (
                &$announced,
            ): void {
                $announced++;
            });

            foreach ([1, 2, 3] as $ignored) {
                self::assertSame(200, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            }

            self::assertSame(1, $announced);
            self::assertCount(
                1,
                AuditLog::query()->where(['action' => 'payment.invoice.failed', 'entityId' => $this->tx])->fetchAll(),
            );
            self::assertSame('failed', $this->invoice()['status']);
            self::assertSame(3, (int) $this->journal()[0]['attempts']);

            $this->driver->parser = null;
            self::assertSame(200, $this->deliver($app, $this->signed('42.00'))->getStatusCode());

            $this->assertCredited($user->id, 42.0);
            self::assertSame('paid', $this->invoice()['status']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_refused_notification_is_journaled_without_a_key_and_no_secret_reaches_the_table(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $leaks = ['echo' => self::SECRET, 'card' => '4111111111111111', 'email' => 'john.doe@example.com'];

            $forged = $this->request('POST', ['tx' => $this->tx, 'amount' => '42.00', 'sign' => md5('forged')]
            + $leaks);
            $forged->headers->set('X-Api-Key', self::SECRET);
            $forged->headers->set('X-Trace', 'echo ' . self::SECRET);
            $forged->headers->set('Authorization', 'Bearer tok_live_1');

            self::assertSame(400, $this->deliver($app, $forged)->getStatusCode());
            $this->assertNothingCredited($user->id);

            $rows = $this->journal();
            self::assertCount(1, $rows);
            self::assertSame(['rejected', 'invalid_notification', 'webhook', 'POST', '198.51.100.20'], [
                $rows[0]['state'],
                $rows[0]['reason'],
                $rows[0]['origin'],
                $rows[0]['http_method'],
                $rows[0]['ip'],
            ]);
            self::assertNull($rows[0]['event_key']);
            self::assertStringContainsString($this->tx, (string) $rows[0]['body'], 'what is not secret stays readable');

            $valid = $this->request('POST', $this->signedParams('42.00') + $leaks);
            $valid->headers->set('X-Trace', 'echo ' . self::SECRET);
            self::assertSame(200, $this->deliver($app, $valid)->getStatusCode());

            $stored = '';
            foreach ($this->journal() as $row) {
                $stored .= $row['headers'] . "\n" . $row['body'] . "\n" . $row['reason'] . "\n";
            }

            self::assertCount(2, $this->journal());
            foreach ([
                self::SECRET,
                urlencode(self::SECRET),
                md5('forged'),
                FakeNativeGateway::sign($this->tx, '42.00', self::SECRET),
                'tok_live_1',
                '411111',
                'john.doe',
            ] as $leak) {
                self::assertStringNotContainsString($leak, $stored);
            }
            self::assertStringContainsString('1111', $stored);
            self::assertStringContainsString(rawurlencode('j***@example.com'), $stored);
        } finally {
            $this->cleanup();
        }
    }

    public function test_invoice_is_found_by_the_gateway_payment_id_only_inside_its_gateway(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed(externalId: 'pi_own');
            $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(
                null,
                '42.00',
                'evt_1',
                'pi_unknown',
            );

            self::assertSame(400, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            $this->assertNothingCredited($user->id);

            $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(null, '42.00', 'evt_2', 'pi_own');

            self::assertSame(200, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            $this->assertCredited($user->id, 42.0);
        } finally {
            $this->cleanup();
        }
    }

    public function test_gateway_payment_id_of_another_gateways_invoice_matches_nothing(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed(self::OTHER, 'pi_foreign');
            $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(
                null,
                '42.00',
                'evt_1',
                'pi_foreign',
            );

            self::assertSame(400, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            $this->assertNothingCredited($user->id);
            self::assertSame(['rejected', 'invoice_not_found'], [
                $this->journal()[0]['state'],
                $this->journal()[0]['reason'],
            ]);
        } finally {
            $this->cleanup();
        }
    }

    public function test_payment_teaches_the_invoice_its_gateway_id_and_refunds_naming_only_that_id_apply_once_each(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $intake = $app->get(GatewayIntake::class);
            $refund = static fn(string $id): GatewayEvent => GatewayEvent::refund(
                null,
                Money::ofMajor('10.00', 'RUB'),
                $id,
                'pi_9',
            );

            $intake->apply(GatewayEvent::paid($this->tx, '42.00', 'evt_1', 'pi_9'), self::ADAPTER, 'webhook');
            self::assertSame('pi_9', $this->invoice()['external_id']);

            self::assertSame('accepted', $intake->apply($refund('re_1'), self::ADAPTER, 'webhook')->status->value);
            self::assertSame('accepted', $intake->apply($refund('re_2'), self::ADAPTER, 'webhook')->status->value);
            self::assertSame(22.0, $this->balance($user->id), 'two refunds of one amount are two refunds');

            self::assertSame('duplicate', $intake->apply($refund('re_2'), self::ADAPTER, 'webhook')->status->value);
            self::assertSame(22.0, $this->balance($user->id));

            $total = GatewayEvent::refundedTotal(null, Money::ofMajor('30.00', 'RUB'), 'pi_9');
            self::assertSame('accepted', $intake->apply($total, self::ADAPTER, 'poll')->status->value);
            self::assertSame('duplicate', $intake->apply($total, self::ADAPTER, 'poll')->status->value);
            self::assertSame(12.0, $this->balance($user->id), 'a cumulative total applies only what is new');
        } finally {
            $this->cleanup();
        }
    }

    public function test_our_own_failure_answers_503_spends_no_limit_and_the_next_delivery_credits(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $working = $app->get(AuditLogService::class);
            $app->bind(AuditLogService::class, new class() extends AuditLogService {
                public function __construct()
                {
                }

                public function record(...$arguments): never
                {
                    throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused');
                }
            });

            // More than the invalid-notification limit allows: none may count.
            for ($i = 0; $i < 8; $i++) {
                $response = $this->deliver($app, $this->signed('42.00'));

                self::assertSame(503, $response->getStatusCode());
                self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            }

            $this->assertNothingCredited($user->id);
            self::assertSame(['failed', 'internal_error', 8], [
                $this->journal()[0]['state'],
                $this->journal()[0]['reason'],
                (int) $this->journal()[0]['attempts'],
            ]);

            $app->bind(AuditLogService::class, $working);

            self::assertSame(200, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            $this->assertCredited($user->id, 42.0);
            self::assertSame('processed', $this->journal()[0]['state']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_started_payment_is_pending_with_the_gateway_id_and_a_pending_event_never_touches_a_paid_invoice(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $this->driver->starter = static fn(): Checkout => Checkout::redirect(
                'https://pay.example.test/',
            )->externalId('pi_started');

            $app->bind(FluteRequest::class, $this->signed('42.00'));
            $invoice = PaymentInvoice::findOne(['transactionId' => $this->tx]);
            $gateway = PaymentGatewayEntity::findOne(['adapter' => self::ADAPTER]);
            $app->get(GatewayCheckout::class)->start($invoice, $gateway);

            self::assertSame(['pending', 'pi_started'], [$this->invoice()['status'], $this->invoice()['external_id']]);

            $intake = $app->get(GatewayIntake::class);
            $intake->apply(GatewayEvent::paid($this->tx, '42.00', 'evt_1'), self::ADAPTER, 'webhook');
            $intake->apply(GatewayEvent::pending($this->tx, 'evt_2'), self::ADAPTER, 'webhook');
            $intake->apply(GatewayEvent::failed($this->tx, 'late', 'evt_3'), self::ADAPTER, 'webhook');

            self::assertSame(['paid', 1], [$this->invoice()['status'], (int) $this->invoice()['is_paid']]);
        } finally {
            $this->cleanup();
        }
    }

    public function test_overdue_unpaid_invoice_expires_a_paid_or_current_one_does_not_and_expired_is_still_credited(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $past = new DateTimeImmutable('-1 hour');
            $paidTx = $this->tx . '_paid';
            $currentTx = $this->tx . '_current';

            db()->update('payment_invoices', ['expires_at' => $past], ['transaction_id' => $this->tx])->run();
            foreach ([
                [$paidTx, true, 'paid', $past],
                [$currentTx, false, 'created', new DateTimeImmutable('+1 hour')],
            ] as [$tx, $paid, $status, $expires]) {
                db()
                    ->insert('payment_invoices')
                    ->values([
                        'gateway' => self::ADAPTER,
                        'transaction_id' => $tx,
                        'amount' => 1,
                        'original_amount' => 1,
                        'is_paid' => $paid,
                        'status' => $status,
                        'expires_at' => $expires,
                        'user_id' => $user->id,
                        'created_at' => new DateTimeImmutable(),
                    ])
                    ->run();
            }

            $task = $app->get(TaskScheduler::class)->get('payments.expire');
            self::assertNotNull($task, 'the invoice housekeeping is a scheduled task');
            self::assertSame('*/10 * * * *', $task->expression());

            self::assertGreaterThanOrEqual(1, $app->get(InvoiceStates::class)->expire());

            self::assertSame('expired', $this->invoice()['status']);
            self::assertSame('paid', $this->invoice($paidTx)['status']);
            self::assertSame('created', $this->invoice($currentTx)['status']);

            self::assertSame(200, $this->deliver($app, $this->signed('42.00'))->getStatusCode());
            self::assertSame(
                'paid',
                $this->invoice()['status'],
                'the money is already taken: an expired invoice is credited',
            );
            self::assertSame(42.0, $this->balance($user->id));
        } finally {
            db()
                ->delete('payment_invoices')
                ->where('transaction_id', 'like', $this->tx . '\_%')
                ->run();
            $this->cleanup();
        }
    }

    public function test_new_invoice_starts_created_with_the_configured_term(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $app->get(ConfigurationService::class)->set('lk.invoice_ttl_minutes', 30);

            $creator = new class(new EventDispatcher()) extends InvoiceCreator {
                public function term(string $adapter): DateTimeImmutable
                {
                    return $this->expiresAt($adapter);
                }
            };

            $minutes = ( $creator->term(self::OTHER)->getTimestamp() - time() ) / 60;
            self::assertEqualsWithDelta(30, $minutes, 0.2);

            $this->driver->definition = $this->driver->definition()->invoiceTtl(5);
            $minutes = ( $creator->term(self::ADAPTER)->getTimestamp() - time() ) / 60;
            self::assertEqualsWithDelta(5, $minutes, 0.2, 'the driver names its own term');

            self::assertSame('created', $this->invoice()['status']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_retention_drops_refused_rows_after_two_weeks_and_everything_after_ninety_days(): void
    {
        $app = $this->boot();

        try {
            foreach ([
                ['rejected',  20,  'old-rejected'],
                ['rejected',  5,   'fresh-rejected'],
                ['processed', 20,  'kept-processed'],
                ['processed', 100, 'old-processed'],
            ] as [$state, $days, $reason]) {
                db()
                    ->insert('payment_webhook_events')
                    ->values([
                        'gateway' => self::ADAPTER,
                        'origin' => 'webhook',
                        'state' => $state,
                        'reason' => $reason,
                        'received_at' => new DateTimeImmutable("-{$days} days"),
                    ])
                    ->run();
            }

            $app->get(RetentionCleanupService::class)->run();

            $left = array_column($this->journal(), 'reason');
            sort($left);
            self::assertSame(['fresh-rejected', 'kept-processed'], $left);
        } finally {
            $this->cleanup();
        }
    }

    public function test_legacy_webhook_of_a_configured_gateway_leaves_a_masked_trail_row_and_an_unknown_gateway_none(): void
    {
        $_SERVER['REMOTE_ADDR'] = '198.51.100.20';
        $app = $this->boot('/api/lk/handle/' . self::OTHER);

        try {
            $gateway = new PaymentGatewayEntity();
            $gateway->name = 'PHPUnit Legacy ' . bin2hex(random_bytes(4));
            $gateway->adapter = self::OTHER;
            $gateway->enabled = true;
            $gateway->fee = 0.0;
            $gateway->bonus = 0.0;
            $gateway->setSettings(['merchant' => 'shop-1', 'secretKey' => self::SECRET]);
            $gateway->save();

            $request = FluteRequest::create(
                '/api/lk/handle/' . self::OTHER,
                'POST',
                [
                    'order' => $this->tx,
                    'SIGN' => 'abcdef0123456789',
                    'echo' => self::SECRET,
                ],
                server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '198.51.100.20'],
            );
            $app->bind(FluteRequest::class, $request);

            $controller = new PaymentsApiController();
            foreach ([self::OTHER, 'NoSuchGw' . bin2hex(random_bytes(4))] as $name) {
                try {
                    $controller->handle($request, $name);
                } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                    // debug mode rethrows the driver failure; the trail row is written before that
                }
            }

            $rows = db()->select()->from('payment_webhook_events')->where('origin', 'legacy')->run()->fetchAll();
            $rows = array_values(array_filter($rows, fn(array $row): bool => str_contains(
                (string) $row['body'],
                $this->tx,
            )));

            self::assertCount(1, $rows, 'only a configured gateway is journaled');
            self::assertSame([self::OTHER, 'rejected', null], [
                $rows[0]['gateway'],
                $rows[0]['state'],
                $rows[0]['event_key'],
            ]);
            self::assertStringNotContainsString(self::SECRET, $rows[0]['body']);
            self::assertStringNotContainsString(urlencode(self::SECRET), $rows[0]['body']);
            self::assertStringNotContainsString('abcdef0123456789', $rows[0]['body']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_drivers_claiming_one_gateway_get_a_controlled_503_on_every_webhook_address(): void
    {
        $app = $this->boot();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, new FakeNativeGateway());

        /** @var RouterInterface $router */
        $router = $app->get(RouterInterface::class);
        $router->registerAttributeRoutesFromClass(PaymentsApiController::class);

        try {
            $user = $this->seed();

            foreach (['/api/payments/' . self::ADAPTER . '/webhook', '/api/lk/handle/' . self::ADAPTER] as $uri) {
                // More than the invalid-notification limit: a conflict of ours spends none of it.
                for ($i = 0; $i < 7; $i++) {
                    $request = FluteRequest::create($uri, 'POST', $this->signedParams('42.00'), server: [
                        'HTTP_ACCEPT' => 'application/json',
                        'REMOTE_ADDR' => '198.51.100.20',
                    ]);
                    $app->bind(FluteRequest::class, $request);
                    $response = $router->dispatch($request);

                    self::assertSame(503, $response->getStatusCode(), $uri);
                    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                }
            }

            $this->assertNothingCredited($user->id);
        } finally {
            $this->cleanup();
        }
    }

    public function test_payer_return_handled_by_the_driver_is_never_cacheable(): void
    {
        $app = $this->boot('/lk/success');

        try {
            $user = $this->seed();
            $this->driver->definition = $this->driver->definition()->handlesReturn();

            $request = FluteRequest::create(
                '/lk/success',
                'GET',
                ['invoice' => $this->tx] + $this->signedParams('42.00'),
                server: [
                    'REMOTE_ADDR' => '198.51.100.20',
                ],
            );
            $request->setSession(new Session(new MockArraySessionStorage()));
            $app->bind(FluteRequest::class, $request);
            $app->get(RequestStack::class)->push($request);

            $response = ( new PaymentsViewController() )->paymentSuccess($request);

            self::assertInstanceOf(Response::class, $response);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertCredited($user->id, 42.0);
            self::assertSame('return', $this->journal()[0]['origin']);
        } finally {
            $this->cleanup();
        }
    }

    private function boot(?string $uri = null): App
    {
        $app = $this->bootApp($uri ?? '/api/payments/' . self::ADAPTER . '/webhook', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();

        $this->driver = new FakeNativeGateway();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->email = 'phpunit_journal_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_journal_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(string $invoiceGateway = self::ADAPTER, ?string $externalId = null): User
    {
        $user = new User();
        $user->name = 'PHPUnit Journal';
        $user->email = $this->email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Native ' . bin2hex(random_bytes(4));
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings(['secret' => self::SECRET]);
        $gateway->save();

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = $invoiceGateway;
        $invoice->transactionId = $this->tx;
        $invoice->amount = 42.0;
        $invoice->originalAmount = 42.0;
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = false;
        $invoice->externalId = $externalId;
        $invoice->save();

        return $user;
    }

    private function deliver(App $app, FluteRequest $request): Response
    {
        return $app->get(GatewayIntake::class)->handle(self::ADAPTER, $request, NotificationKind::Webhook);
    }

    private function signed(string $amount): FluteRequest
    {
        return $this->request('POST', $this->signedParams($amount));
    }

    /** @return array<string, string> */
    private function signedParams(string $amount): array
    {
        return [
            'tx' => $this->tx,
            'amount' => $amount,
            'sign' => FakeNativeGateway::sign($this->tx, $amount, self::SECRET),
        ];
    }

    /** @param array<string, string> $params */
    private function request(string $method, array $params): FluteRequest
    {
        return FluteRequest::create('/api/payments/' . self::ADAPTER . '/webhook', $method, $params, server: [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
    }

    /**
     * @return list<string> worker outputs
     */
    private function race(int $workers): array
    {
        $startAt = (string) ( microtime(true) + 2.5 );
        $procs = [];
        $pipes = [];

        for ($i = 0; $i < $workers; $i++) {
            $procs[$i] = proc_open(
                [
                    PHP_BINARY,
                    __DIR__ . '/Fixtures/gateway-intake-race-worker.php',
                    $startAt,
                    self::ADAPTER,
                    $this->tx,
                    '42.00',
                    self::SECRET,
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            if ($out[$i] === '') {
                $out[$i] = 'no output: ' . $err;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> journal rows of the test gateway, oldest first */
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

    /** @return array<string, mixed> the invoice row as the database has it */
    private function invoice(?string $tx = null): array
    {
        return db()
            ->select()
            ->from('payment_invoices')
            ->where('transaction_id', $tx ?? $this->tx)
            ->run()
            ->fetch();
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    private function assertCredited(int $userId, float $amount): void
    {
        self::assertSame(1, (int) $this->invoice()['is_paid']);
        self::assertSame($amount, $this->balance($userId));
        self::assertCount(
            1,
            BalanceHistory::query()->where(['user_id' => $userId])->fetchAll(),
            'exactly one top-up row, however many times the gateway repeats itself',
        );
    }

    private function assertNothingCredited(int $userId): void
    {
        self::assertSame(0, (int) $this->invoice()['is_paid']);
        self::assertSame(0.0, $this->balance($userId));
        self::assertCount(0, BalanceHistory::query()->where(['user_id' => $userId])->fetchAll());
    }

    private function cleanup(): void
    {
        GatewaySandbox::refillInvalidAttempts(self::ADAPTER, '198.51.100.20');
        db()
            ->delete('payment_webhook_events')
            ->where(
                'gateway',
                'IN',
                new \Cycle\Database\Injection\Parameter([
                    self::ADAPTER,
                    self::OTHER,
                ]),
            )
            ->run();

        foreach (AuditLog::query()->where(['entityId' => $this->tx])->fetchAll() as $entry) {
            $entry->delete();
        }

        $user = User::query()->where(['email' => $this->email])->fetchOne();
        if ($user instanceof User) {
            db()
                ->delete('payment_reversals')
                ->where('invoice_id', 'IN', db()->select('id')->from('payment_invoices')->where('user_id', $user->id))
                ->run();
            db()->delete('balance_histories')->where('user_id', $user->id)->run();
            db()->delete('payment_invoices')->where('user_id', $user->id)->run();
        }

        db()->delete('payment_invoices')->where('transaction_id', $this->tx)->run();
        db()
            ->delete('payment_gateways')
            ->where(
                'adapter',
                'IN',
                new \Cycle\Database\Injection\Parameter([
                    self::ADAPTER,
                    self::OTHER,
                ]),
            )
            ->run();

        if ($user instanceof User) {
            $user->delete();
        }
    }
}
