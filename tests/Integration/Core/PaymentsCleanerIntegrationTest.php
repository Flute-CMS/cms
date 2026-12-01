<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Handlers\DeleteInvoiceAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\PaymentsCleaner;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentsCleanerIntegrationTest extends IntegrationTestCase
{
    public function test_old_unpaid_invoices_are_purged_but_a_transfer_awaiting_staff_is_kept(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Cleaner';
        $user->email = 'phpunit_cleaner_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        $old = new DateTimeImmutable('-90 days');
        $tx = [];
        $rows = [
            InvoiceStates::CREATED => null,
            InvoiceStates::PENDING => 'ext-1',
            InvoiceStates::REVIEW => null,
            InvoiceStates::DECIDING => null,
            'code' => 'code:' . hash('sha256', 'phpunit'),
        ];
        foreach ($rows as $key => $externalId) {
            $tx[$key] = 'phpunit-clean-' . bin2hex(random_bytes(4));
            db()
                ->insert('payment_invoices')
                ->values([
                    'gateway' => 'phpunit',
                    'transaction_id' => $tx[$key],
                    'amount' => 100,
                    'original_amount' => 100,
                    'is_paid' => 0,
                    'status' => $key === 'code' ? InvoiceStates::CREATED : $key,
                    'external_id' => $externalId,
                    'user_id' => $user->id,
                    'created_at' => $old,
                ])
                ->run();
        }

        try {
            cache()->delete('flute.payments.check_old');
            app(PaymentsCleaner::class)->cleanOldPayments();

            $left = db()->select('transaction_id')->from('payment_invoices')->where('user_id', $user->id)->fetchAll();
            $left = array_column($left, 'transaction_id');
            sort($left);
            $kept = [$tx[InvoiceStates::REVIEW], $tx[InvoiceStates::DECIDING], $tx['code']];
            sort($kept);

            self::assertSame($kept, $left);
        } finally {
            db()->delete('payment_invoices', ['user_id' => $user->id])->run();
            db()->delete('users', ['id' => $user->id])->run();
        }
    }

    public function test_an_invoice_paid_after_it_was_loaded_is_not_deleted(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Cleaner';
        $user->email = 'phpunit_cleaner_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        try {
            $tx = 'phpunit-clean-' . bin2hex(random_bytes(4));
            db()
                ->insert('payment_invoices')
                ->values([
                    'gateway' => 'phpunit',
                    'transaction_id' => $tx,
                    'amount' => 100,
                    'original_amount' => 100,
                    'is_paid' => 0,
                    'user_id' => $user->id,
                    'created_at' => new DateTimeImmutable(),
                ])
                ->run();
            $invoice = PaymentInvoice::findOne(['transactionId' => $tx]);
            self::assertFalse($invoice->isPaid);

            db()->update('payment_invoices', ['is_paid' => 1], ['id' => $invoice->id])->run();
            $result = ( new DeleteInvoiceAction() )(PageContext::permissive(['id' => $invoice->id]));

            self::assertFalse($result->isOk());
            self::assertCount(1, db()->select('id')->from('payment_invoices')->where('id', $invoice->id)->fetchAll());
        } finally {
            db()->delete('payment_invoices', ['user_id' => $user->id])->run();
            db()->delete('users', ['id' => $user->id])->run();
        }
    }
}
