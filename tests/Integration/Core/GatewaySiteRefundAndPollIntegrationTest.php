<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Handlers\RefundInvoiceAction;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceRefundSurface;
use Flute\Admin\Packages\Players\Tables\PlayerCardTables;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\InvoiceRef;
use Flute\Core\Modules\Payments\Gateway\StatusPoller;
use Flute\Tests\Integration\Core\Fixtures\CapableNativeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/**
 * What core asks a gateway by itself: refunds through the gateway and polling a started payment (payments.poll).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewaySiteRefundAndPollIntegrationTest extends IntegrationTestCase
{
    private const SECRET = 'phpunit-capable-secret';

    private GatewaySandbox $sandbox;

    /** @var list<User|Role|Permission> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for($this->bootApp('/admin/payment/invoices'), CapableNativeGateway::class, [
            'secret' => self::SECRET,
        ]);
        CapableNativeGateway::$poll = CapableNativeGateway::$refund = null;
        CapableNativeGateway::$polled = CapableNativeGateway::$refunded = [];
        user()->setCurrentUser($this->staff('admin.payments'));
    }

    protected function tearDown(): void
    {
        user()->clearCurrentUser();
        foreach ($this->created as $record) {
            if ($record instanceof User) {
                db()->delete('audit_logs')->where('actor_id', $record->id)->run();
                db()->delete('user_roles')->where('user_id', $record->id)->run();
            }
        }
        $this->sandbox->cleanup();
        foreach ($this->created as $record) {
            if ($record instanceof User) {
                db()->delete('users')->where('id', $record->id)->run();
            } else {
                $record->delete();
            }
        }

        parent::tearDown();
    }

    public function test_refund_through_the_gateway_is_applied_once_whatever_repeats(): void
    {
        $invoice = $this->paid('100.00');
        $tx = (string) $invoice->transactionId;
        $form = ['id' => $invoice->id, 'amount' => '30', 'reason' => 'asked', 'via_gateway' => '1', 'nonce' => 'ab12'];

        $first = ( new RefundInvoiceAction() )(PageContext::permissive($form));

        self::assertSame('success', $this->toast($first)['type']);
        self::assertTrue($first->hasDedicatedAudit());
        self::assertCount(1, CapableNativeGateway::$refunded);
        [$reference, $amount, $reason] = CapableNativeGateway::$refunded[0];
        self::assertSame([$tx, 3000, 'RUB', 'asked'], [
            $reference->transactionId,
            $amount->minor,
            $amount->currency,
            $reason,
        ]);
        self::assertSame(70.0, $this->sandbox->balance($invoice));

        // The same form again: the gateway is not asked twice.
        $again = ( new RefundInvoiceAction() )(PageContext::permissive($form));

        self::assertSame('info', $this->toast($again)['type']);
        self::assertCount(1, CapableNativeGateway::$refunded);
        self::assertSame(70.0, $this->sandbox->balance($invoice));

        // The gateway's own notification about that refund.
        $notified = $this->sandbox->deliver($this->sandbox->notification([
            'tx' => $tx,
            'amount' => '30.00',
            'refund' => 'rf-1',
            'sign' => CapableNativeGateway::sign($tx, '30.00', self::SECRET),
        ]));

        self::assertSame(200, $notified->getStatusCode());
        self::assertSame(70.0, $this->sandbox->balance($invoice));
        self::assertSame(1, $this->reversals($invoice));

        $audit = db()
            ->select('payload')
            ->from('audit_logs')
            ->where('action', 'admin.payment.refund_via_gateway')
            ->where('entity_id', (string) $invoice->id)
            ->fetchAll();
        self::assertCount(2, $audit, 'every press is on record');
        self::assertStringContainsString('rf-1', (string) $audit[0]['payload']);
        self::assertSame('duplicate', json_decode((string) $audit[1]['payload'], true)['outcome']);
        db()->delete('audit_logs', [
            'action' => 'admin.payment.refund_via_gateway',
            'entity_id' => (string) $invoice->id,
        ])->run();
    }

    public function test_a_refusal_of_the_gateway_changes_nothing(): void
    {
        $invoice = $this->paid('100.00');
        CapableNativeGateway::$refund = static function (): never {
            throw new GatewayException('insufficient funds at the gateway');
        };

        $result = ( new RefundInvoiceAction() )(PageContext::permissive([
            'id' => $invoice->id,
            'amount' => '30',
            'via_gateway' => '1',
            'nonce' => 'cd34',
        ]));

        self::assertFalse($result->isOk());
        self::assertSame(100.0, $this->sandbox->balance($invoice));
        self::assertSame(0, $this->reversals($invoice));
    }

    public function test_more_than_is_left_never_reaches_the_gateway_and_the_switch_off_keeps_the_manual_path(): void
    {
        $invoice = $this->paid('100.00');

        $over = ( new RefundInvoiceAction() )(PageContext::permissive([
            'id' => $invoice->id,
            'amount' => '100.01',
            'via_gateway' => '1',
            'nonce' => 'ef56',
        ]));

        self::assertFalse($over->isOk());
        self::assertSame([], CapableNativeGateway::$refunded);

        $manual = ( new RefundInvoiceAction() )(PageContext::permissive([
            'id' => $invoice->id,
            'amount' => '40',
            'nonce' => 'ef57',
        ]));

        self::assertSame('success', $this->toast($manual)['type']);
        self::assertSame([], CapableNativeGateway::$refunded, 'without the switch the gateway is not called');
        self::assertSame(60.0, $this->sandbox->balance($invoice));
    }

    public function test_the_refund_dialog_and_the_player_card_follow_what_happened(): void
    {
        $invoice = $this->paid('100.00');
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-payment', path('app/Core/Modules/Admin/Packages/Payment/Resources/views'));

        $dialog = (string) ( new InvoiceRefundSurface() )->render(PageContext::permissive(['id' => $invoice->id]));
        self::assertStringContainsString(e(__('admin-payment.refunds.via_gateway')), $dialog);
        self::assertStringNotContainsString(e(__('admin-payment.refunds.psp_note')), $dialog);
        self::assertStringNotContainsString(
            'PSP',
            $dialog,
            'the gateway path does not send the admin to the dashboard',
        );

        $manual = ( new RefundInvoiceAction() )(PageContext::permissive([
            'id' => $invoice->id,
            'amount' => '100',
            'nonce' => 'ef58',
        ]));
        self::assertSame('success', $this->toast($manual)['type']);

        $rows = iterator_to_array(PlayerCardTables::payments(User::findByPK($invoice->user->id))->getRows(), false);
        self::assertSame(
            ['tone' => 'danger', 'label' => __('admin-payment.status.refunded')],
            $rows[0]['state'],
            'the player card shows the refund the invoices screen shows',
        );
    }

    public function test_an_admin_refunds_their_own_invoice_only_as_a_boss(): void
    {
        $invoice = $this->paid('100.00');
        $form = ['id' => $invoice->id, 'amount' => '10', 'nonce' => 'aa01'];

        $this->created[] = $invoice->user;
        $invoice->user->addRole($this->role('admin.payments'));
        $invoice->user->save();
        user()->setCurrentUser($invoice->user);
        $refused = ( new RefundInvoiceAction() )(PageContext::permissive($form));

        self::assertSame('error', $this->toast($refused)['type']);
        self::assertSame(0, $this->reversals($invoice));

        $invoice->user->addRole($this->role('admin.boss'));
        $invoice->user->save();
        user()->clearCurrentUser();
        user()->setCurrentUser($invoice->user);
        $done = ( new RefundInvoiceAction() )(PageContext::permissive($form));

        self::assertSame('success', $this->toast($done)['type']);
        self::assertSame(1, $this->reversals($invoice));
    }

    public function test_poll_credits_a_paid_invoice_once(): void
    {
        $invoice = $this->started('100.00');
        CapableNativeGateway::$poll = static fn(InvoiceRef $ref): GatewayEvent => GatewayEvent::paid(
            $ref->transactionId,
            $ref->amount,
            externalId: $ref->externalId,
        );
        $poller = app(StatusPoller::class);

        self::assertSame(1, $poller->run());
        self::assertSame('ext-1', CapableNativeGateway::$polled[0]->externalId);
        self::assertSame(100.0, $this->sandbox->balance($invoice));

        self::assertSame(0, $poller->run(new DateTimeImmutable('+1 hour')), 'a paid invoice is not asked about');
        self::assertSame(1, $this->sandbox->ledgerRows($invoice));
    }

    public function test_unpaid_invoice_is_asked_again_at_a_growing_interval_until_it_expires(): void
    {
        $invoice = $this->started('100.00');
        $poller = app(StatusPoller::class);
        $start = new DateTimeImmutable();

        self::assertSame(1, $poller->run($start));
        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertNotNull($this->row($invoice)['polled_at']);

        self::assertSame(0, $poller->run($start->modify('+4 minutes')), 'not before the gateway interval');
        self::assertSame(1, $poller->run($start->modify('+6 minutes')));
        self::assertSame(
            0,
            $poller->run($start->modify('+11 minutes 30 seconds')),
            'the second wait is longer than the first',
        );
        self::assertSame(1, $poller->run($start->modify('+13 minutes')));

        self::assertSame(0, $poller->run($start->modify('+3 hours')), 'an expired invoice is left alone');
    }

    public function test_one_failing_invoice_does_not_stop_the_batch_and_a_disabled_gateway_is_not_asked(): void
    {
        $broken = $this->started('100.00', 'ext-broken');
        $fine = $this->started('50.00', 'ext-fine');
        CapableNativeGateway::$poll = static fn(InvoiceRef $ref): GatewayEvent => $ref->externalId === 'ext-broken'
            ? throw new RuntimeException('gateway answered nonsense')
            : GatewayEvent::paid($ref->transactionId, $ref->amount);

        self::assertSame(2, app(StatusPoller::class)->run());
        self::assertFalse($this->sandbox->isPaid($broken));
        self::assertNotNull($this->row($broken)['polled_at'], 'the failing invoice waits for its next turn too');
        self::assertSame(50.0, $this->sandbox->balance($fine));

        db()->update('payment_gateways', ['enabled' => false], ['id' => $this->sandbox->gateway->id])->run();
        orm()->getHeap()->clean();

        self::assertSame(0, app(StatusPoller::class)->run(new DateTimeImmutable('+20 minutes')));
    }

    private function paid(string $amount): PaymentInvoice
    {
        $invoice = $this->sandbox->invoice($amount);
        $tx = (string) $invoice->transactionId;

        $this->sandbox->deliver($this->sandbox->notification([
            'tx' => $tx,
            'amount' => $amount,
            'sign' => CapableNativeGateway::sign($tx, $amount, self::SECRET),
        ]));
        self::assertSame((float) $amount, $this->sandbox->balance($invoice));
        $staff = (int) user()->getCurrentUser()?->id;
        orm()->getHeap()->clean();
        // A staff entity from before the clean would be inserted again as the audit or refund actor.
        user()->setCurrentUser(User::findByPK($staff));

        return PaymentInvoice::findOne(['transactionId' => $tx]);
    }

    /** An invoice whose payment was started at the gateway an instant ago. */
    private function started(string $amount, string $externalId = 'ext-1'): PaymentInvoice
    {
        $invoice = $this->sandbox->invoice($amount);

        db()->update(
            'payment_invoices',
            [
                'status' => 'pending',
                'external_id' => $externalId,
                'expires_at' => new DateTimeImmutable('+2 hours'),
            ],
            ['id' => $invoice->id],
        )->run();
        orm()->getHeap()->clean();

        return $invoice;
    }

    /** @return array<string, mixed> */
    private function row(PaymentInvoice $invoice): array
    {
        return db()->select()->from('payment_invoices')->where('id', $invoice->id)->fetchAll()[0];
    }

    private function reversals(PaymentInvoice $invoice): int
    {
        return count(db()->select('id')->from('payment_reversals')->where('invoice_id', $invoice->id)->fetchAll());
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

    private function staff(string $permissionName): User
    {
        $user = new User();
        $user->name = 'PHPUnit Refund Staff';
        $user->email = 'phpunit_refund_' . bin2hex(random_bytes(8)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->addRole($this->role($permissionName));
        $user->save();
        array_unshift($this->created, $user);

        return $user;
    }

    private function role(string $permissionName): Role
    {
        $own = null;
        $permission = Permission::query()->where(['name' => $permissionName])->fetchOne();
        if (!$permission instanceof Permission) {
            $permission = $own = new Permission();
            $permission->name = $permissionName;
            $permission->desc = $permissionName;
            $permission->save();
        }

        $role = new Role();
        $role->name = 'phpunit_refund_' . bin2hex(random_bytes(3));
        $role->priority = 50;
        $role->addPermission($permission);
        $role->save();
        $this->created[] = $role;
        if ($own !== null) {
            $this->created[] = $own;
        }

        return $role;
    }
}
