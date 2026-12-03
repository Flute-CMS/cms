<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\LoggerService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Integration\Core\Fixtures\FakeGateway;
use Flute\Tests\Integration\Core\Fixtures\OmnipayPHPUnitFakeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Monolog\Handler\TestHandler;
use Omnipay\Common\AbstractGateway;
use Omnipay\Common\GatewayInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A legacy gateway that posts the result to the payer's return address: the post only names the invoice,
 * the driver's own verification decides the credit, exactly as on the webhook.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyReturnPostbackIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'PHPUnitFake';
    private const IP = '198.51.100.47';

    private string $email = '';

    private string $tx = '';

    public function test_post_the_driver_refuses_credits_nothing(): void
    {
        $app = $this->boot(new FakeGateway());

        try {
            $user = $this->seed();

            // The driver returns no verified transaction id for this post.
            $this->post($app, [
                'status' => 'success',
                'invoice_id' => $this->tx,
                'amount' => '42.00',
                'unsigned_id' => '1',
            ]);

            self::assertSame(0.0, $this->balance($user));
            self::assertFalse($this->paid());
        } finally {
            $this->cleanup();
        }
    }

    public function test_post_the_driver_verifies_credits_once_and_a_get_never(): void
    {
        $app = $this->boot(new FakeGateway());

        try {
            $user = $this->seed();
            $params = ['status' => 'success', 'invoice_id' => $this->tx, 'amount' => '42.00'];

            $this->dispatch($app, 'GET', $params);
            self::assertFalse($this->paid(), 'the payer coming back with a GET is not a notification');

            $this->post($app, $params);
            $this->post($app, $params);

            self::assertTrue($this->paid());
            self::assertSame(42.0, $this->balance($user));
            self::assertCount(1, db()->select()->from('balance_histories')->where('user_id', $user->id)->fetchAll());
        } finally {
            $this->cleanup();
        }
    }

    /** A gateway client's exception message may quote a URL with a key in it. */
    public function test_failing_driver_is_logged_by_its_class_never_its_message(): void
    {
        $app = $this->boot(new class() extends AbstractGateway {
            public function getName(): string
            {
                return 'Failing';
            }

            public function completePurchase(array $input): never
            {
                throw new RuntimeException('cURL error 7 for https://api.gw.test/?key=live_sk_456');
            }
        });

        try {
            $user = $this->seed();
            $logged = new TestHandler();
            app(LoggerService::class)->getLogger('flute')->pushHandler($logged);

            $this->post($app, ['status' => 'success', 'invoice_id' => $this->tx, 'amount' => '42.00']);

            self::assertTrue($logged->hasWarningThatContains('payments.success.postback.handle_failed'));
            self::assertStringNotContainsString('live_sk_456', (string) json_encode($logged->getRecords()));
            self::assertSame(0.0, $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    private function boot(AbstractGateway $gateway): App
    {
        $app = $this->bootApp('/lk/success', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();

        if (!class_exists('\\Omnipay\\PHPUnitFake\\Gateway', false)) {
            class_alias(OmnipayPHPUnitFakeGateway::class, '\\Omnipay\\PHPUnitFake\\Gateway');
        }

        $factory = new class($gateway) extends GatewayFactory {
            public function __construct(
                private AbstractGateway $gateway,
            ) {
            }

            public function create(PaymentGatewayEntity $gatewayEntity): GatewayInterface
            {
                return $this->gateway;
            }
        };
        $app->bind(
            GatewayInitializer::class,
            new GatewayInitializer($factory, $app->get(PaymentPromo::class), new EventDispatcher()),
        );
        $app->get(RouterInterface::class)->registerAttributeRoutesFromClass(PaymentsViewController::class);

        $this->email = 'phpunit_return_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_return_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Return';
        $user->email = $this->email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Return ' . bin2hex(random_bytes(4));
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->additional = '[]';
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->save();

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = self::ADAPTER;
        $invoice->transactionId = $this->tx;
        $invoice->amount = 42.0;
        $invoice->originalAmount = 42.0;
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = false;
        $invoice->save();

        return $user;
    }

    /** @param array<string, string> $params */
    private function post(App $app, array $params): void
    {
        $this->dispatch($app, 'POST', $params);
    }

    /** @param array<string, string> $params */
    private function dispatch(App $app, string $method, array $params): void
    {
        $request = FluteRequest::create('/lk/success', $method, $params, server: ['REMOTE_ADDR' => self::IP]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $request);
        $app->get(RequestStack::class)->push($request);

        self::assertSame(200, $app->get(RouterInterface::class)->dispatch($request)->getStatusCode());
    }

    private function paid(): bool
    {
        return (bool) db()
            ->select('is_paid')
            ->from('payment_invoices')
            ->where('transaction_id', $this->tx)
            ->run()
            ->fetchColumn();
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }

    private function cleanup(): void
    {
        $db = db();
        $db->delete('buckets', ['id' => base64_encode(hash(
            'sha256',
            "units\n12\npayments.return\n" . self::IP,
            true,
        ))])->run();
        $db->delete('audit_logs', ['entity_id' => $this->tx])->run();
        $db->delete('payment_webhook_events', ['gateway' => self::ADAPTER])->run();
        $db->delete('payment_invoices', ['transaction_id' => $this->tx])->run();
        $db->delete('payment_gateways', ['adapter' => self::ADAPTER])->run();

        foreach ($db->select('id')->from('users')->where('email', $this->email)->fetchAll() as $row) {
            $db->delete('balance_histories', ['user_id' => (int) $row['id']])->run();
            $db->delete('users', ['id' => (int) $row['id']])->run();
        }
    }
}
