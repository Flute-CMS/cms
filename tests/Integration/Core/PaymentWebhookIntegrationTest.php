<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core {
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\Entities\AuditLog;
    use Flute\Core\Database\Entities\BalanceHistory;
    use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
    use Flute\Core\Database\Entities\PaymentInvoice;
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
    use Flute\Core\Modules\Payments\Exceptions\PaymentException;
    use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
    use Flute\Tests\Integration\Core\Fixtures\FakeGateway;
    use Flute\Tests\Integration\Core\Fixtures\FakeGatewayFactory;
    use Flute\Tests\Integration\Core\Fixtures\OmnipayPHPUnitFakeGateway;
    use Flute\Tests\Support\IntegrationTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Symfony\Component\EventDispatcher\EventDispatcher;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class PaymentWebhookIntegrationTest extends IntegrationTestCase
    {
        public function test_successful_webhook_marks_invoice_paid_and_writes_balance_ledger(): void
        {
            $app = $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST');
            $app->get(DatabaseConnection::class)->getOrm();

            $email = 'phpunit_payment_' . bin2hex(random_bytes(8)) . '@example.test';
            $adapter = 'PHPUnitFake';
            $transactionId = 'phpunit_invoice_' . bin2hex(random_bytes(8));

            if (!class_exists('\\Omnipay\\PHPUnitFake\\Gateway', false)) {
                class_alias(OmnipayPHPUnitFakeGateway::class, '\\Omnipay\\PHPUnitFake\\Gateway');
            }

            $this->deleteGateway($adapter);
            $this->deleteUserByEmail($email);
            $this->deleteInvoiceByTransactionId($transactionId);
            $this->deleteAuditLogs($transactionId);

            try {
                $user = new User();
                $user->name = 'PHPUnit Payment';
                $user->email = $email;
                $user->verified = true;
                $user->approved = true;
                $user->balance = 0.0;
                $user->save();

                $gateway = new PaymentGatewayEntity();
                $gateway->name = 'PHPUnit Gateway ' . bin2hex(random_bytes(4));
                $gateway->adapter = $adapter;
                $gateway->enabled = true;
                $gateway->fee = 0.0;
                $gateway->bonus = 0.0;
                $gateway->save();

                $invoice = new PaymentInvoice();
                $invoice->user = $user;
                $invoice->gateway = $adapter;
                $invoice->transactionId = $transactionId;
                $invoice->amount = 42.0;
                $invoice->originalAmount = 42.0;
                $invoice->promoCode = null;
                $invoice->currency = null;
                $invoice->isPaid = false;
                $invoice->save();

                request()->setMethod('POST');
                request()->request->replace([
                    'invoice_id' => $transactionId,
                    'amount' => '42.00',
                    'gateway_noise' => 'callback payload must not be recursively mined',
                ]);

                $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());

                $processor->handlePayment($adapter);

                $paidInvoice = PaymentInvoice::query()->where(['transactionId' => $transactionId])->fetchOne();
                self::assertInstanceOf(PaymentInvoice::class, $paidInvoice);
                self::assertTrue($paidInvoice->isPaid);
                self::assertInstanceOf(\DateTimeImmutable::class, $paidInvoice->paidAt);

                $paidUser = User::query()->where(['id' => $user->id])->fetchOne();
                self::assertInstanceOf(User::class, $paidUser);
                self::assertSame(42.0, round($paidUser->balance, 2));

                $entries = BalanceHistory::query()->where(['user_id' => $user->id])->fetchAll();
                self::assertCount(1, $entries);
                self::assertInstanceOf(BalanceHistory::class, $entries[0]);
                self::assertSame(BalanceHistory::TYPE_TOPUP, $entries[0]->type);
                self::assertSame(42.0, round($entries[0]->amount, 2));
                self::assertSame(42.0, round($entries[0]->balanceAfter, 2));
                self::assertSame('payment', $entries[0]->source);
                self::assertSame(round($paidUser->balance, 2), round($entries[0]->amount, 2));

                $audit = AuditLog::query()
                    ->where(['action' => 'payment.invoice.paid', 'entityId' => $transactionId])
                    ->fetchOne();
                self::assertInstanceOf(AuditLog::class, $audit);
                self::assertSame('payment.invoice', $audit->entity);
                self::assertEquals(
                    [
                        'invoice_id' => $paidInvoice->id,
                        'user_id' => $paidUser->id,
                        'gateway' => $adapter,
                        'amount' => 42.0,
                        'credited_amount' => 42.0,
                        'verified_amount' => 42.0,
                        'balance_after' => 42.0,
                    ],
                    $audit->getPayload(),
                );
            } finally {
                $this->deleteAuditLogs($transactionId);
                $this->deleteInvoiceByTransactionId($transactionId);
                $this->deleteGateway($adapter);
                $this->deleteUserByEmail($email);
            }
        }

        public function test_webhook_with_forged_transaction_id_is_rejected_and_nothing_credited(): void
        {
            $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();

            $email = 'phpunit_payment_' . bin2hex(random_bytes(8)) . '@example.test';
            $adapter = 'PHPUnitFake';
            $transactionId = 'phpunit_invoice_' . bin2hex(random_bytes(8));

            $this->cleanupFixtures($adapter, $email, $transactionId);

            try {
                [$user] = $this->seedPaidableInvoice($adapter, $transactionId, $email, 42.0);

                request()->setMethod('POST');
                request()->request->replace([
                    'invoice_id' => 'forged_' . bin2hex(random_bytes(8)),
                    'amount' => '42.00',
                ]);

                $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());

                try {
                    $processor->handlePayment($adapter);
                    self::fail('Forged transaction id must not resolve to an invoice');
                } catch (PaymentException $e) {
                    self::assertStringContainsString("Invoice wasn't found", $e->getMessage());
                }

                $this->assertNothingCredited($user->id, $transactionId);
            } finally {
                $this->cleanupFixtures($adapter, $email, $transactionId);
            }
        }

        public function test_invoice_named_only_outside_the_verified_answer_is_never_credited(): void
        {
            $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();

            $email = 'phpunit_payment_' . bin2hex(random_bytes(8)) . '@example.test';
            $adapter = 'PHPUnitFake';
            $transactionId = 'phpunit_invoice_' . bin2hex(random_bytes(8));

            $this->cleanupFixtures($adapter, $email, $transactionId);

            try {
                [$user] = $this->seedPaidableInvoice($adapter, $transactionId, $email, 42.0);
                config()->set('lk.allow_legacy_payment_callback_lookup', true);

                request()->setMethod('POST');
                request()->request->replace([
                    'invoice_id' => $transactionId,
                    'transactionId' => $transactionId,
                    'memo' => $transactionId,
                    'amount' => '42.00',
                    'unsigned_id' => '1',
                ]);

                $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());

                try {
                    $processor->handlePayment($adapter);
                    self::fail('An invoice named only in the body must not be credited');
                } catch (PaymentException $e) {
                    self::assertStringContainsString('Unable to resolve transaction id', $e->getMessage());
                }

                $this->assertNothingCredited($user->id, $transactionId);
            } finally {
                $this->cleanupFixtures($adapter, $email, $transactionId);
            }
        }

        public function test_zero_amount_invoice_is_never_credited(): void
        {
            $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();

            $email = 'phpunit_payment_' . bin2hex(random_bytes(8)) . '@example.test';
            $adapter = 'PHPUnitFake';
            $transactionId = 'phpunit_invoice_' . bin2hex(random_bytes(8));

            $this->cleanupFixtures($adapter, $email, $transactionId);

            try {
                [$user] = $this->seedPaidableInvoice($adapter, $transactionId, $email, 0.0);

                request()->setMethod('POST');
                request()->request->replace([
                    'invoice_id' => $transactionId,
                    'amount' => '0.00',
                ]);

                $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());

                try {
                    $processor->handlePayment($adapter);
                    self::fail('Zero-amount invoice must never be auto-credited');
                } catch (PaymentException $e) {
                    self::assertStringContainsString('non-positive expected amount', $e->getMessage());
                }

                $this->assertNothingCredited($user->id, $transactionId);
            } finally {
                $this->cleanupFixtures($adapter, $email, $transactionId);
            }
        }

        public function test_unsigned_amount_is_rejected_by_default_and_credits_only_when_allowed(): void
        {
            $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();

            $email = 'phpunit_payment_' . bin2hex(random_bytes(8)) . '@example.test';
            $adapter = 'PHPUnitFake';
            $transactionId = 'phpunit_invoice_' . bin2hex(random_bytes(8));

            $this->cleanupFixtures($adapter, $email, $transactionId);

            try {
                [$user] = $this->seedPaidableInvoice($adapter, $transactionId, $email, 42.0);

                // `unsigned_only` makes the fake driver return null from getAmount(),
                // leaving the amount only in raw (signature-free) payload fields.
                request()->setMethod('POST');
                request()->request->replace([
                    'invoice_id' => $transactionId,
                    'amount' => '42.00',
                    'unsigned_only' => '1',
                ]);

                $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());

                try {
                    $processor->handlePayment($adapter);
                    self::fail('Amount from unsigned payload fields must not be trusted by default');
                } catch (PaymentException $e) {
                    self::assertStringContainsString('did not return amount', $e->getMessage());
                }

                $this->assertNothingCredited($user->id, $transactionId);

                config()->set('lk.allow_unsigned_amount_fallback', true);

                $processor->handlePayment($adapter);

                $paidUser = User::query()->where(['id' => $user->id])->fetchOne();
                self::assertInstanceOf(User::class, $paidUser);
                self::assertSame(42.0, round($paidUser->balance, 2));
            } finally {
                $this->cleanupFixtures($adapter, $email, $transactionId);
            }
        }

        public function test_invalid_webhook_flood_throttles_attacker_ip_but_not_other_ips(): void
        {
            $_SERVER['REMOTE_ADDR'] = '198.51.100.10';
            $gatewayName = 'NoSuchGw' . bin2hex(random_bytes(6));
            $this
                ->bootApp('/api/lk/handle/' . $gatewayName, 'POST')
                ->get(DatabaseConnection::class)
                ->getOrm();

            request()->setMethod('POST');
            request()->headers->set('Accept', 'application/json');
            request()->server->set('REMOTE_ADDR', '198.51.100.10');

            $controller = new PaymentsApiController();
            $got429 = false;

            // Every call fails signature/gateway validation, so each one consumes the
            // per-IP invalid bucket until the attacker is throttled.
            for ($i = 0; $i < 40; $i++) {
                try {
                    $response = $controller->handle(request(), $gatewayName);

                    if ($response->getStatusCode() === 429) {
                        $got429 = true;

                        break;
                    }
                } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
                    // debug mode rethrows the underlying PaymentException — still counted
                }
            }

            self::assertTrue($got429, 'Flood of invalid webhooks must eventually hit 429 for the attacker IP');

            // A caller from a different IP (the real gateway) must not be blocked by
            // the attacker's bucket: it reaches validation instead of getting 429.
            request()->server->set('REMOTE_ADDR', '203.0.113.99');

            try {
                $response = $controller->handle(request(), $gatewayName);
                self::assertNotSame(429, $response->getStatusCode());
            } catch (\Throwable $e) {
                self::assertStringNotContainsString('Too many', $e->getMessage());
            }
        }

        /**
         * @return array{User, PaymentInvoice}
         */
        private function seedPaidableInvoice(
            string $adapter,
            string $transactionId,
            string $email,
            float $amount,
        ): array {
            if (!class_exists('\\Omnipay\\PHPUnitFake\\Gateway', false)) {
                class_alias(OmnipayPHPUnitFakeGateway::class, '\\Omnipay\\PHPUnitFake\\Gateway');
            }

            $user = new User();
            $user->name = 'PHPUnit Payment';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $gateway = new PaymentGatewayEntity();
            $gateway->name = 'PHPUnit Gateway ' . bin2hex(random_bytes(4));
            $gateway->adapter = $adapter;
            $gateway->enabled = true;
            $gateway->additional = '[]';
            $gateway->fee = 0.0;
            $gateway->bonus = 0.0;
            $gateway->save();

            $invoice = new PaymentInvoice();
            $invoice->user = $user;
            $invoice->gateway = $adapter;
            $invoice->transactionId = $transactionId;
            $invoice->amount = $amount;
            $invoice->originalAmount = $amount;
            $invoice->promoCode = null;
            $invoice->currency = null;
            $invoice->isPaid = false;
            $invoice->save();

            return [$user, $invoice];
        }

        private function assertNothingCredited(int $userId, string $transactionId): void
        {
            $invoice = PaymentInvoice::query()->where(['transactionId' => $transactionId])->fetchOne();
            self::assertInstanceOf(PaymentInvoice::class, $invoice);
            self::assertFalse($invoice->isPaid);

            $user = User::query()->where(['id' => $userId])->fetchOne();
            self::assertInstanceOf(User::class, $user);
            self::assertSame(0.0, round($user->balance, 2));

            self::assertCount(0, BalanceHistory::query()->where(['user_id' => $userId])->fetchAll());
        }

        private function cleanupFixtures(string $adapter, string $email, string $transactionId): void
        {
            $this->deleteAuditLogs($transactionId);
            $this->deleteInvoiceByTransactionId($transactionId);
            $this->deleteGateway($adapter);
            $this->deleteUserByEmail($email);
        }

        private function deleteInvoiceByTransactionId(string $transactionId): void
        {
            $invoice = PaymentInvoice::query()->where(['transactionId' => $transactionId])->fetchOne();
            if ($invoice instanceof PaymentInvoice) {
                $invoice->delete();
            }
        }

        private function deleteGateway(string $adapter): void
        {
            $gateway = PaymentGatewayEntity::query()->where(['adapter' => $adapter])->fetchOne();
            if ($gateway instanceof PaymentGatewayEntity) {
                $gateway->delete();
            }
        }

        private function deleteAuditLogs(string $transactionId): void
        {
            foreach (AuditLog::query()->where(['entityId' => $transactionId])->fetchAll() as $entry) {
                if ($entry instanceof AuditLog) {
                    $entry->delete();
                }
            }
        }

        private function deleteUserByEmail(string $email): void
        {
            $user = User::query()->where(['email' => $email])->fetchOne();
            if (!$user instanceof User) {
                return;
            }

            foreach (BalanceHistory::query()->where(['user_id' => $user->id])->fetchAll() as $entry) {
                if ($entry instanceof BalanceHistory) {
                    $entry->delete();
                }
            }

            $user->delete();
        }
    }
}
