<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A gateway notification against the real credit path: signature decides, amount is verified,
 * the invoice must belong to the gateway, a repeat credits nothing.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayIntakeIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'FakeNative';
    private const SECRET = 'phpunit-secret';

    private string $email = '';

    private string $tx = '';

    public function test_paid_notification_credits_once_and_a_repeat_changes_nothing(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed(self::ADAPTER, 42.0);
            $intake = $app->get(GatewayIntake::class);

            $first = $intake->handle(self::ADAPTER, $this->signed('42.00'), NotificationKind::Webhook);

            self::assertSame([200, 'YES'], [$first->getStatusCode(), $first->getContent()]);
            $this->assertCredited($user->id, 42.0);

            $second = $intake->handle(self::ADAPTER, $this->signed('42.00'), NotificationKind::Webhook);

            self::assertSame([200, 'YES'], [$second->getStatusCode(), $second->getContent()]);
            $this->assertCredited($user->id, 42.0);
        } finally {
            $this->cleanup();
        }
    }

    public function test_wrong_signature_credits_nothing(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed(self::ADAPTER, 42.0);

            $response = $app->get(GatewayIntake::class)->handle(
                self::ADAPTER,
                $this->request('POST', ['tx' => $this->tx, 'amount' => '42.00', 'sign' => md5('forged')]),
                NotificationKind::Webhook,
            );

            self::assertSame([400, 'rejected'], [$response->getStatusCode(), $response->getContent()]);
            $this->assertNothingCredited($user->id);
        } finally {
            $this->cleanup();
        }
    }

    public function test_signed_amount_below_the_invoice_credits_nothing(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed(self::ADAPTER, 42.0);

            $response = $app->get(GatewayIntake::class)->handle(
                self::ADAPTER,
                $this->signed('1.00'),
                NotificationKind::Webhook,
            );

            self::assertSame(400, $response->getStatusCode());
            $this->assertNothingCredited($user->id);
        } finally {
            $this->cleanup();
        }
    }

    public function test_invoice_of_another_gateway_is_not_credited(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed('SomeOtherGateway', 42.0);

            $response = $app->get(GatewayIntake::class)->handle(
                self::ADAPTER,
                $this->signed('42.00'),
                NotificationKind::Webhook,
            );

            self::assertSame(400, $response->getStatusCode());
            $this->assertNothingCredited($user->id);
        } finally {
            $this->cleanup();
        }
    }

    public function test_both_webhook_addresses_reach_the_driver_without_csrf_and_get_is_refused(): void
    {
        $app = $this->boot();

        /** @var RouterInterface $router */
        $router = $app->get(RouterInterface::class);
        $router->registerAttributeRoutesFromClass(PaymentsApiController::class);

        try {
            $user = $this->seed(self::ADAPTER, 42.0);

            $get = $this->request('GET', $this->signedParams('42.00'), '/api/lk/handle/' . self::ADAPTER);
            $app->bind(FluteRequest::class, $get);
            self::assertSame(405, $router->dispatch($get)->getStatusCode());
            $this->assertNothingCredited($user->id);

            $legacyAddress = $this->request('POST', $this->signedParams('42.00'), '/api/lk/handle/' . self::ADAPTER);
            $app->bind(FluteRequest::class, $legacyAddress);
            $response = $router->dispatch($legacyAddress);

            self::assertSame([200, 'YES'], [$response->getStatusCode(), $response->getContent()]);
            $this->assertCredited($user->id, 42.0);

            $canonical = $this->signed('42.00');
            $app->bind(FluteRequest::class, $canonical);
            $repeat = $router->dispatch($canonical);

            self::assertSame([200, 'YES'], [$repeat->getStatusCode(), $repeat->getContent()]);
            $this->assertCredited($user->id, 42.0);
        } finally {
            $this->cleanup();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/api/payments/' . self::ADAPTER . '/webhook', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, FakeNativeGateway::class);

        $this->email = 'phpunit_native_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_native_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(string $invoiceGateway, float $amount): User
    {
        $user = new User();
        $user->name = 'PHPUnit Native Payment';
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
        $invoice->amount = $amount;
        $invoice->originalAmount = $amount;
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = false;
        $invoice->save();

        return $user;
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
    private function request(string $method, array $params, ?string $uri = null): FluteRequest
    {
        return FluteRequest::create($uri ?? '/api/payments/' . self::ADAPTER . '/webhook', $method, $params, server: [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
    }

    private function assertCredited(int $userId, float $amount): void
    {
        $invoice = PaymentInvoice::query()->where(['transactionId' => $this->tx])->fetchOne();
        self::assertInstanceOf(PaymentInvoice::class, $invoice);
        self::assertTrue($invoice->isPaid);

        $user = User::query()->where(['id' => $userId])->fetchOne();
        self::assertInstanceOf(User::class, $user);
        self::assertSame($amount, round($user->balance, 2));

        $entries = BalanceHistory::query()->where(['user_id' => $userId])->fetchAll();
        self::assertCount(1, $entries, 'exactly one top-up row, however many times the gateway repeats itself');
    }

    private function assertNothingCredited(int $userId): void
    {
        $invoice = PaymentInvoice::query()->where(['transactionId' => $this->tx])->fetchOne();
        self::assertInstanceOf(PaymentInvoice::class, $invoice);
        self::assertFalse($invoice->isPaid);

        $user = User::query()->where(['id' => $userId])->fetchOne();
        self::assertInstanceOf(User::class, $user);
        self::assertSame(0.0, round($user->balance, 2));
        self::assertCount(0, BalanceHistory::query()->where(['user_id' => $userId])->fetchAll());
    }

    private function cleanup(): void
    {
        GatewaySandbox::refillInvalidAttempts(self::ADAPTER, '198.51.100.20');
        foreach (AuditLog::query()->where(['entityId' => $this->tx])->fetchAll() as $entry) {
            $entry->delete();
        }

        db()->delete('payment_webhook_events')->where('gateway', self::ADAPTER)->run();
        PaymentInvoice::query()->where(['transactionId' => $this->tx])->fetchOne()?->delete();
        PaymentGatewayEntity::query()->where(['adapter' => self::ADAPTER])->fetchOne()?->delete();

        $user = User::query()->where(['email' => $this->email])->fetchOne();
        if ($user instanceof User) {
            foreach (BalanceHistory::query()->where(['user_id' => $user->id])->fetchAll() as $entry) {
                $entry->delete();
            }

            $user->delete();
        }
    }
}
