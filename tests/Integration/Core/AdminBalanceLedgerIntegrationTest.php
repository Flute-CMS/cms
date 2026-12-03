<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every balance change writes a ledger row in the same transaction; the admin edit path must too.
 * UserService::adminAdjustBalance keeps sum(BalanceHistory.amount) == User.balance, records the signed delta as
 * TYPE_ADMIN, and treats an unchanged target as a no-op.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminBalanceLedgerIntegrationTest extends IntegrationTestCase
{
    public function test_admin_balance_edit_goes_through_the_ledger_and_keeps_the_invariant(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_admin_ledger_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit Admin Ledger';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $stored = User::query()->where('email', $email)->fetchOne();
            self::assertInstanceOf(User::class, $stored);

            user()->topup(100.0, $stored, 'phpunit', 'topup');

            // Absolute target 100 -> 30: delta -70 recorded as an admin debit.
            user()->adminAdjustBalance(30.0, $stored, 'admin', 'edit down');

            user()->adminAdjustBalance(30.0, $stored, 'admin', 'no change');

            // 30 -> 45.5: delta +15.5 recorded as an admin credit.
            user()->adminAdjustBalance(45.5, $stored, 'admin', 'edit up');

            $reloaded = User::query()->where('id', $stored->id)->fetchOne();
            self::assertInstanceOf(User::class, $reloaded);

            $entries = BalanceHistory::query()->where(['user_id' => $stored->id])->fetchAll();

            self::assertCount(3, $entries, 'an unchanged admin target must not write a ledger row');

            $sum = 0.0;
            $adminAmounts = [];
            foreach ($entries as $entry) {
                self::assertInstanceOf(BalanceHistory::class, $entry);
                $sum += $entry->amount;
                if ($entry->type === BalanceHistory::TYPE_ADMIN) {
                    $adminAmounts[] = round($entry->amount, 2);
                    self::assertSame('admin', $entry->source);
                }
            }

            sort($adminAmounts);
            self::assertSame([-70.0, 15.5], $adminAmounts, 'admin rows must carry the signed delta, not the absolute');

            self::assertSame(45.5, round($reloaded->balance, 2));
            self::assertSame(round($reloaded->balance, 2), round($sum, 2));
        } finally {
            $this->deleteUserByEmail($email);
        }
    }

    /**
     * Give/Take delta applied under the lock: a payment landing after render is added to, never overwritten;
     * a debit past zero is refused and writes nothing.
     */
    public function test_admin_delta_adds_to_a_concurrent_credit_and_refuses_overdraft(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_admin_delta_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit Admin Delta';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $stored = User::query()->where('email', $email)->fetchOne();
            self::assertInstanceOf(User::class, $stored);

            user()->topup(10.0, $stored, 'phpunit', 'topup');
            // A payment lands behind the stale entity's back.
            db()->update('users', ['balance' => 25.0], ['id' => $stored->id])->run();

            user()->adminChangeBalance(5.0, $stored, 'compensation');
            self::assertSame(30.0, round($stored->balance, 2), 'the delta applies to the locked balance');

            $refused = false;
            try {
                user()->adminChangeBalance(-31.0, $stored, 'too much');
            } catch (\Flute\Core\Exceptions\BalanceNotEnoughException) {
                $refused = true;
            }
            self::assertTrue($refused, 'a debit past zero must be refused');

            $admin = BalanceHistory::query()
                ->where(['user_id' => $stored->id, 'type' => BalanceHistory::TYPE_ADMIN])
                ->fetchAll();
            self::assertCount(1, $admin, 'the refused debit wrote no ledger row');
            self::assertSame('compensation', $admin[0]->description);
            self::assertSame(30.0, round((float) User::query()->where('id', $stored->id)->fetchOne()?->balance, 2));

            // The same form posted twice (same nonce) applies once.
            self::assertTrue(user()->adminChangeBalance(1.0, $stored, 'once', 'formnonce1'));
            self::assertFalse(user()->adminChangeBalance(1.0, $stored, 'once', 'formnonce1'));
            self::assertSame(31.0, round($stored->balance, 2), 'a replayed nonce must not move the balance');
        } finally {
            $this->deleteUserByEmail($email);
        }
    }

    private function deleteUserByEmail(string $email): void
    {
        $user = User::query()->where('email', $email)->fetchOne();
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
