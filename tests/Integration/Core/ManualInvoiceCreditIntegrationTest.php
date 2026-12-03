<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Payment\Handlers\BulkDeleteInvoicesAction;
use Flute\Admin\Packages\Payment\Handlers\BulkMarkInvoicesPaidAction;
use Flute\Admin\Packages\Payment\Handlers\DeleteInvoiceAction;
use Flute\Admin\Packages\Payment\Handlers\MarkInvoiceChargebackAction;
use Flute\Admin\Packages\Payment\Handlers\MarkInvoicePaidAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * «Mark paid» in the admin is a real top-up: balance, ledger row and both audit rows, never a bare flag.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ManualInvoiceCreditIntegrationTest extends IntegrationTestCase
{
    private GatewaySandbox $sandbox;

    /** @var list<User|Role|Permission> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for(
            $this->bootApp('/admin/payment/invoices', 'POST'),
            FakeNativeGateway::class,
            ['secret' => 'phpunit-manual-secret'],
        );
    }

    protected function tearDown(): void
    {
        user()->clearCurrentUser();
        if (isset($this->sandbox)) {
            foreach ($this->created as $row) {
                if ($row instanceof User) {
                    db()->delete('audit_logs')->where('actor_id', $row->id)->run();
                    db()->delete('user_roles')->where('user_id', $row->id)->run();
                    db()->delete('users')->where('id', $row->id)->run();
                } else {
                    $row->delete();
                }
            }
            $this->sandbox->cleanup();
        }

        parent::tearDown();
    }

    public function test_mark_paid_credits_the_balance_once_and_audits_both_rows(): void
    {
        $invoice = $this->sandbox->invoice('42.00');
        user()->setCurrentUser($this->staff('admin.payments'));

        ( new MarkInvoicePaidAction() )(PageContext::permissive(['id' => $invoice->id]));
        ( new MarkInvoicePaidAction() )(PageContext::permissive(['id' => $invoice->id]));

        $this->assertCreditedOnce($invoice, 42.0);
    }

    public function test_bulk_mark_paid_credits_each_selected_invoice_once(): void
    {
        $first = $this->sandbox->invoice('42.00');
        $second = $this->sandbox->invoice('10.00');
        user()->setCurrentUser($this->staff('admin.payments'));

        ( new BulkMarkInvoicesPaidAction() )(PageContext::permissive(['selected' => [
            $first->id,
            $second->id,
            $first->id,
        ]]));

        $this->assertCreditedOnce($first, 42.0);
        $this->assertCreditedOnce($second, 10.0);
    }

    public function test_a_paid_invoice_is_never_deleted_single_or_in_bulk(): void
    {
        $paid = $this->sandbox->invoice('42.00');
        $unpaid = $this->sandbox->invoice('10.00');
        user()->setCurrentUser($this->staff('admin.payments'));
        ( new MarkInvoicePaidAction() )(PageContext::permissive(['id' => $paid->id]));

        $single = ( new DeleteInvoiceAction() )(PageContext::permissive(['id' => $paid->id]));
        ( new BulkDeleteInvoicesAction() )(PageContext::permissive(['selected' => [$paid->id, $unpaid->id]]));

        self::assertFalse($single->isOk());
        $left = db()
            ->select('id')
            ->from('payment_invoices')
            ->where('id', 'IN', new Parameter([$paid->id, $unpaid->id]));
        self::assertSame([$paid->id], array_map(intval(...), array_column($left->fetchAll(), 'id')));
    }

    public function test_staff_without_the_payments_right_credits_nothing(): void
    {
        $invoice = $this->sandbox->invoice('42.00');
        user()->setCurrentUser($this->staff(null));

        ( new MarkInvoicePaidAction() )(PageContext::permissive(['id' => $invoice->id]));
        ( new BulkMarkInvoicesPaidAction() )(PageContext::permissive(['selected' => [$invoice->id]]));

        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertSame(0.0, $this->sandbox->balance($invoice));
        self::assertSame(0, $this->sandbox->ledgerRows($invoice));
    }

    public function test_staff_cannot_charge_back_their_own_invoice(): void
    {
        $invoice = $this->sandbox->invoice('42.00');
        user()->setCurrentUser($this->staff('admin.payments'));
        ( new MarkInvoicePaidAction() )(PageContext::permissive(['id' => $invoice->id]));

        $owner = User::findByPK($invoice->user->id);
        self::assertInstanceOf(User::class, $owner);
        $owner->addRole($this->role('admin.payments'));
        $owner->save();
        user()->setCurrentUser($owner);

        try {
            ( new MarkInvoiceChargebackAction() )(PageContext::permissive(['id' => $invoice->id]));

            self::assertNull(PaymentChargeback::findOne(['invoice_id' => $invoice->id]));
            self::assertSame(42.0, $this->sandbox->balance($invoice));
        } finally {
            db()->delete('user_roles')->where('user_id', $owner->id)->run();
        }
    }

    private function assertCreditedOnce(PaymentInvoice $invoice, float $amount): void
    {
        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame($amount, $this->sandbox->balance($invoice));
        self::assertSame(1, $this->sandbox->ledgerRows($invoice));
        self::assertSame(1, $this->audits('payment.invoice.paid', (string) $invoice->transactionId));
        self::assertSame(1, $this->audits('admin.payment.invoice_marked_paid', (string) $invoice->id));
    }

    private function audits(string $action, string $entityId): int
    {
        return db()->select()->from('audit_logs')->where('action', $action)->where('entity_id', $entityId)->count();
    }

    private function staff(?string $permissionName): User
    {
        $user = new User();
        $user->name = 'PHPUnit Manual Staff';
        $user->email = 'phpunit_manual_' . bin2hex(random_bytes(8)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->addRole($this->role($permissionName));
        $user->save();
        array_unshift($this->created, $user);

        return $user;
    }

    private function role(?string $permissionName): Role
    {
        $role = new Role();
        $role->name = 'phpunit_manual_' . bin2hex(random_bytes(3));
        $role->priority = 50;
        $own = null;
        if ($permissionName !== null) {
            $permission = Permission::query()->where(['name' => $permissionName])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = $own = new Permission();
                $permission->name = $permissionName;
                $permission->desc = $permissionName;
                $permission->save();
            }
            $role->addPermission($permission);
        }
        $role->save();
        $this->created[] = $role;
        if ($own !== null) {
            $this->created[] = $own;
        }

        return $role;
    }
}
