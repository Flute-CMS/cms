<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BalanceLedgerIntegrationTest extends IntegrationTestCase
{
    public function test_balance_operations_keep_ledger_sum_equal_to_user_balance(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_ledger_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit Ledger';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $storedUser = User::query()->where('email', $email)->fetchOne();
            self::assertInstanceOf(User::class, $storedUser);

            user()->topup(100.0, $storedUser, 'phpunit', 'topup');
            user()->unbalance(35.5, $storedUser, 'phpunit', 'purchase');
            user()->refund(10.25, $storedUser, 'phpunit', 'refund');

            $reloadedUser = User::query()->where('id', $storedUser->id)->fetchOne();
            self::assertInstanceOf(User::class, $reloadedUser);

            $entries = BalanceHistory::query()->where(['user_id' => $storedUser->id])->fetchAll();
            self::assertCount(3, $entries);

            $sum = 0.0;
            $types = [];
            foreach ($entries as $entry) {
                self::assertInstanceOf(BalanceHistory::class, $entry);
                $sum += $entry->amount;
                $types[] = $entry->type;
            }

            sort($types);

            self::assertSame(
                [
                    BalanceHistory::TYPE_PURCHASE,
                    BalanceHistory::TYPE_REFUND,
                    BalanceHistory::TYPE_TOPUP,
                ],
                $types,
            );
            self::assertSame(74.75, round($reloadedUser->balance, 2));
            self::assertSame(round($reloadedUser->balance, 2), round($sum, 2));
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
