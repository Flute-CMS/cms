<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Payment\Handlers\ReplayWebhookEventAction;
use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Pages\WebhookEventListPage;
use Flute\Admin\Packages\Payment\Queries\WebhookEventListQuery;
use Flute\Admin\Packages\Payment\Surfaces\WebhookEventSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The notification journal in the admin: who may see it, that rows show the masked request, and that a failed notification is re-applied once, behind a fresh sign-in, with an audit row.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebhookJournalAdminIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'JournalNative';
    private const SECRET = 'phpunit-journal-s3cret';
    private const CARD = '4111111111111111';

    private string $email = '';

    private string $tx = '';

    public function test_journal_lists_and_filters_notifications_without_the_stored_request(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $this->deliver($app, $this->signed('42.00'));
            $this->deliver($app, $this->request(['tx' => $this->tx, 'amount' => '42.00', 'sign' => 'forged']));

            $all = $this->page(['gateway' => self::ADAPTER]);
            self::assertSame(2, $all['total']);
            self::assertSame(['rejected', 'processed'], array_column($all['rows'], 'state'), 'newest first');
            foreach ($all['rows'] as $row) {
                self::assertArrayNotHasKey('body', $row);
                self::assertArrayNotHasKey('headers', $row);
            }

            $paid = $this->page(['gateway' => self::ADAPTER, 'state' => 'processed', 'period' => '7d']);
            self::assertSame(1, $paid['total']);
            self::assertSame($this->tx, $paid['rows'][0]['transaction']);
            self::assertSame('42.00', $paid['rows'][0]['amount']);
            self::assertFalse($paid['rows'][0]['replayable']);

            self::assertSame(1, $this->page([], $this->tx)['total'], 'found by the invoice number');
            self::assertSame(0, $this->page(['gateway' => 'NoSuchGateway'])['total']);
            self::assertSame(0, $this->page(['gateway' => self::ADAPTER], 'another-invoice')['total']);
            self::assertArrayHasKey(self::ADAPTER, WebhookEventListQuery::gatewayOptions());
        } finally {
            $this->cleanup();
        }
    }

    public function test_journal_screen_renders_with_rows_and_empty(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $this->deliver($app, $this->signed('42.00'));
            $table = WebhookEventListPage::TABLE;
            $render =
                static fn(array $filters): string => AdminUI::renderer()->render(( new WebhookEventListPage() )->schema(
                    new PageContext([$table . '_filters' => $filters], [], static fn(): bool => true),
                ));

            $filled = $render(['gateway' => self::ADAPTER]);
            self::assertStringContainsString($this->tx, $filled);
            self::assertStringContainsString('flute-badge--success', $filled);
            self::assertStringContainsString('data-flute-surface-open="' . WebhookEventSurface::ID . '"', $filled);
            self::assertStringContainsString('/admin/payment/events', $filled, 'the Sales tab leads here');
            self::assertStringNotContainsString(self::SECRET, $filled);

            $empty = $render(['gateway' => 'NoSuchGateway']);
            self::assertStringNotContainsString($this->tx, $empty);
            self::assertStringNotContainsString('flute-badge--success', $empty);
        } finally {
            $this->cleanup();
        }
    }

    public function test_journal_needs_the_payments_permission_and_replay_needs_a_fresh_sign_in(): void
    {
        $this->boot();

        try {
            $allowed = new PageContext([], [], static fn(): bool => true);
            $denied = new PageContext([], [], static fn(): bool => false);
            $surface = new WebhookEventSurface();

            self::assertSame('admin.payments', ( new WebhookEventListPage() )->permission());
            self::assertSame('admin.payments', ( new InvoiceViewPage() )->permission());
            self::assertTrue($surface->authorize($allowed));
            self::assertFalse($surface->authorize($denied));
            self::assertSame('admin.payments', $surface->recordFallbackPermission());

            $replay = $surface->actions($allowed)->get('replay');
            self::assertNotNull($replay);
            self::assertSame(['admin.payments'], $replay->permissions());
            self::assertTrue($replay->isAuthorized($allowed));
            self::assertFalse($replay->isAuthorized($denied));
            self::assertTrue($replay->needsElevation($allowed));
            self::assertTrue($replay->hasRecordGuard());
        } finally {
            $this->cleanup();
        }
    }

    public function test_opened_notification_shows_only_the_masked_request(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $sign = FakeNativeGateway::sign($this->tx, '42.00', self::SECRET);
            $this->deliver($app, $this->request([
                'tx' => $this->tx,
                'amount' => '42.00',
                'sign' => $sign,
                'card' => self::CARD,
                'note' => 'key ' . self::SECRET,
            ]));

            $row = $this->journal()[0];
            $html = (string) ( new WebhookEventSurface() )->render(
                new PageContext(['id' => $row['id']], [], static fn(): bool => true),
            );

            self::assertStringContainsString($this->tx, $html);
            self::assertStringContainsString('pay-request__body', $html);
            self::assertStringNotContainsString(self::SECRET, $html);
            self::assertStringNotContainsString(self::CARD, $html);
            self::assertStringNotContainsString($sign, $html);
            self::assertStringNotContainsString('payment-event-replay', $html, 'an applied event offers no replay');

            self::assertNull(( new WebhookEventSurface() )->render(PageContext::permissive(['id' => 0])));
        } finally {
            $this->cleanup();
        }
    }

    public function test_failed_notification_is_replayed_once_through_the_intake_and_audited(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $journal = $app->get(EventJournal::class);
            $event = GatewayEvent::paid($this->tx, '42.00', 'evt_pay_1');

            // What a crash of ours leaves behind: a verified event that was never applied.
            $claim = $journal->capture(self::ADAPTER, $event, 'webhook');
            $journal->finish($claim['id'], new WebhookOutcome(OutcomeStatus::Retry, $event, 'internal_error'));
            self::assertSame(0.0, $this->balance($user->id));

            $html = (string) ( new WebhookEventSurface() )->render(
                new PageContext(['id' => $claim['id']], [], static fn(): bool => true),
            );
            self::assertStringContainsString('payment-event-replay', $html);
            self::assertStringContainsString('_action=replay', $html);

            $replay = new ReplayWebhookEventAction();
            $ctx = PageContext::permissive(['id' => $claim['id']]);

            $first = $replay($ctx);
            self::assertSame('success', $this->toast($first)['type']);
            self::assertTrue($first->hasDedicatedAudit());
            self::assertSame(42.0, $this->balance($user->id));

            $rows = $this->journal();
            self::assertCount(1, $rows, 'the replay claims the row of the event, it does not add one');
            self::assertSame('processed', $rows[0]['state']);
            self::assertSame(2, (int) $rows[0]['attempts']);

            $second = $replay($ctx);
            self::assertSame('error', $this->toast($second)['type'], 'an applied event is not offered again');
            self::assertSame(42.0, $this->balance($user->id));

            $again = $app->get(GatewayIntake::class)->apply($event, self::ADAPTER, 'replay');
            self::assertSame(OutcomeStatus::Duplicate, $again->status);
            self::assertSame(42.0, $this->balance($user->id));

            $audit = AuditLog::query()
                ->where(['action' => 'admin.payment.event_replayed'])
                ->where([
                    'entityId' => (string) $claim['id'],
                ])
                ->fetchAll();
            self::assertCount(1, $audit);
            $payload = (string) json_encode($audit[0]->payload ?? $audit[0]);
            self::assertStringContainsString($this->tx, $payload);
            self::assertStringContainsString('accepted', $payload);
        } finally {
            $this->cleanup();
        }
    }

    public function test_refused_or_unverified_notification_cannot_be_replayed(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seed();
            $this->deliver($app, $this->request(['tx' => $this->tx, 'amount' => '42.00', 'sign' => 'forged']));
            $this->deliver($app, $this->signed('1.00'));

            $rows = $this->journal();
            self::assertSame(['rejected', 'rejected'], array_column($rows, 'state'));
            self::assertNull($rows[0]['event_key'], 'a forged request holds no event');
            self::assertNotNull($rows[1]['event_key'], 'a verified but refused event holds one');

            foreach ($rows as $row) {
                self::assertFalse(WebhookEventListQuery::replayable($row));
                $result = ( new ReplayWebhookEventAction() )(PageContext::permissive(['id' => $row['id']]));
                self::assertSame('error', $this->toast($result)['type']);
            }

            self::assertSame(0.0, $this->balance($user->id));
            self::assertSame(
                [],
                AuditLog::query()
                    ->where(['action' => 'admin.payment.event_replayed'])
                    ->where(
                        'entityId',
                        'IN',
                        new \Cycle\Database\Injection\Parameter(array_map(
                            static fn(array $row): string => (string) $row['id'],
                            $rows,
                        )),
                    )
                    ->fetchAll(),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_every_kind_of_event_is_rebuilt_from_its_row_under_the_same_key(): void
    {
        $app = $this->boot();

        try {
            $journal = $app->get(EventJournal::class);
            $events = [
                GatewayEvent::paid($this->tx, '42.50'),
                GatewayEvent::paid($this->tx, Money::ofMinor(4250, 'USD'), 'evt_1', 'pi_1'),
                GatewayEvent::paid($this->tx, Money::ofMinor(500, 'JPY'), 'evt_jpy'),
                GatewayEvent::failed($this->tx, 'card declined', 'evt_2'),
                GatewayEvent::pending(null, 'evt_3', 'pi_1'),
                GatewayEvent::refund($this->tx, Money::ofMinor(1000, 'RUB'), 're_1', null, 'requested'),
                GatewayEvent::refund($this->tx, null, 're_all'),
                GatewayEvent::refundedTotal($this->tx, Money::ofMinor(3000, 'RUB'), 'pi_1', 'partial'),
                GatewayEvent::disputeOpened(null, 'dp_1:opened', 'pi_1', 'fraud'),
                GatewayEvent::disputeWon($this->tx, 'dp_1:won'),
                GatewayEvent::disputeLost($this->tx, 'dp_1:lost', null, 'fraud'),
            ];

            foreach ($events as $event) {
                $claim = $journal->capture(self::ADAPTER, $event, 'webhook');
                $restored = EventJournal::restore((array) WebhookEventListQuery::find($claim['id']));

                self::assertNotNull($restored, $event->type->value . ' must be rebuildable');
                self::assertSame(EventJournal::key($event), EventJournal::key($restored));
                self::assertEquals($event, $restored);
            }

            $long = GatewayEvent::failed($this->tx, str_repeat('r', 300), 'evt_long');
            $claim = $journal->capture(self::ADAPTER, $long, 'webhook');
            self::assertNotNull(
                EventJournal::restore((array) WebhookEventListQuery::find($claim['id'])),
                'a shortened reason does not change the key',
            );

            self::assertNull(EventJournal::restore(['type' => 'paid', 'event_key' => 'x', 'transaction_id' => 't']));
            self::assertNull(EventJournal::restore(['type' => null, 'event_key' => null]));
        } finally {
            $this->cleanup();
        }
    }

    public function test_invoice_page_shows_what_the_gateway_sent_about_it(): void
    {
        $app = $this->boot();

        try {
            $this->seed();
            $this->deliver($app, $this->signed('42.00'));
            $invoice = PaymentInvoice::findOne(['transactionId' => $this->tx]);
            self::assertInstanceOf(PaymentInvoice::class, $invoice);

            $json = (string) json_encode(
                (new InvoiceViewPage())
                    ->schema(
                        new PageContext(
                            ['id' => $invoice->id],
                            ['id' => (string) $invoice->id],
                            static fn(): bool => true,
                        ),
                    )
                    ->toArray(),
                JSON_UNESCAPED_UNICODE,
            );

            self::assertStringContainsString('"invoice-events"', $json);
            self::assertStringContainsString('"invoice-events-table"', $json);
            self::assertStringNotContainsString(self::SECRET, $json);

            $html = AdminUI::renderer()->render(( new InvoiceViewPage() )->schema(
                new PageContext(['id' => $invoice->id], ['id' => (string) $invoice->id], static fn(): bool => true),
            ));
            self::assertStringContainsString('data-flute-surface-open="' . WebhookEventSurface::ID . '"', $html);
            self::assertStringContainsString('flute-badge--success', $html);
            self::assertStringNotContainsString(self::SECRET, $html);
        } finally {
            $this->cleanup();
        }
    }

    public function test_invoice_header_shows_the_paid_amount_in_the_currency_own_decimals(): void
    {
        $this->boot();
        db()->delete('currencies')->where('code', 'KWD')->run();
        $currency = (int) db()
            ->insert('currencies')
            ->values(['code' => 'KWD', 'minimum_value' => 1, 'exchange_rate' => 5])
            ->run();

        try {
            $this->seed();
            db()
                ->update('payment_invoices', [
                    'currency_id' => $currency,
                    'original_amount' => 10.81,
                    'amount' => 50,
                    'is_paid' => true,
                ])
                ->where('transaction_id', $this->tx)
                ->run();
            orm()->getHeap()->clean();
            $invoice = PaymentInvoice::findOne(['transactionId' => $this->tx]);
            self::assertInstanceOf(PaymentInvoice::class, $invoice);

            $json = (string) json_encode(
                (new InvoiceViewPage())
                    ->schema(
                        new PageContext(
                            ['id' => $invoice->id],
                            ['id' => (string) $invoice->id],
                            static fn(): bool => true,
                        ),
                    )
                    ->toArray(),
                JSON_UNESCAPED_UNICODE,
            );

            self::assertStringContainsString(
                (string) json_encode(__('admin-payment.invoice.title', [
                    ':amount' => '10.810 KWD',
                ]), JSON_UNESCAPED_UNICODE),
                $json,
            );
        } finally {
            $this->cleanup();
            db()->delete('currencies')->where('id', $currency)->run();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/admin/payment/events');
        $app->get(DatabaseConnection::class)->getOrm();

        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make(self::ADAPTER)->fields(Field::secret('secret'))->ack('YES');
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, $driver);

        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-payment', path('app/Core/Modules/Admin/Packages/Payment/Resources/views'));

        $this->email = 'phpunit_journal_admin_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_jadm_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Journal Admin';
        $user->email = $this->email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Journal ' . bin2hex(random_bytes(4));
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings(['secret' => self::SECRET]);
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

    private function deliver(App $app, FluteRequest $request): void
    {
        $app->get(GatewayIntake::class)->handle(self::ADAPTER, $request, NotificationKind::Webhook);
    }

    private function signed(string $amount): FluteRequest
    {
        return $this->request([
            'tx' => $this->tx,
            'amount' => $amount,
            'sign' => FakeNativeGateway::sign($this->tx, $amount, self::SECRET),
        ]);
    }

    /** @param array<string, string> $params */
    private function request(array $params): FluteRequest
    {
        return FluteRequest::create('/api/payments/' . self::ADAPTER . '/webhook', 'POST', $params, server: [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.21',
        ]);
    }

    /**
     * @param array<string, string> $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    private function page(array $filters, string $search = ''): array
    {
        $table = WebhookEventListPage::TABLE;
        $state = TableState::fromQuery(
            [$table . '_filters' => $filters, $table . '_q' => $search],
            $table,
            [],
            ['gateway', 'state', 'period'],
        );

        return ( new WebhookEventListQuery() )->paginate($state);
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

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    /** @return array{message: string, type: string} */
    private function toast(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:toast') {
                return $operation['payload'];
            }
        }

        self::fail('The action answered without a toast.');
    }

    private function cleanup(): void
    {
        $db = db();
        $ids = array_map(
            static fn(array $row): string => (string) $row['id'],
            $db->select('id')->from('payment_webhook_events')->where('gateway', self::ADAPTER)->fetchAll(),
        );
        foreach (AuditLog::query()->where(['action' => 'admin.payment.event_replayed'])->fetchAll() as $entry) {
            if (in_array((string) $entry->entityId, $ids, true)) {
                $entry->delete();
            }
        }
        $db->delete('payment_webhook_events')->where('gateway', self::ADAPTER)->run();

        foreach (AuditLog::query()->where(['entityId' => $this->tx])->fetchAll() as $entry) {
            $entry->delete();
        }

        $user = User::query()->where(['email' => $this->email])->fetchOne();
        if ($user instanceof User) {
            $db->delete('outbox_events')->where('payload', 'REGEXP', self::jsonNumber('user_id', $user->id))->run();
            $db->delete('balance_histories', ['user_id' => $user->id])->run();
            $db->delete('payment_invoices', ['user_id' => $user->id])->run();
            $db->delete('users', ['id' => $user->id])->run();
        }
        $db->delete('payment_gateways', ['adapter' => self::ADAPTER])->run();
    }
}
