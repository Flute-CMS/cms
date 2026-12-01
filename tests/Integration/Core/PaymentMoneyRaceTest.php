<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Concurrent payments of one user, each in its own process, must all go through and the balance must add up.
 * On MariaDB with `innodb_snapshot_isolation` a transaction that read before it waited
 * for the balance row was refused with error 1020.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentMoneyRaceTest extends IntegrationTestCase
{
    private const WORKERS = 4;

    /** @return iterable<string, array{string, bool, float, float}> mode, invoices paid beforehand, balance before and after */
    public static function operations(): iterable
    {
        yield 'credit' => ['credit', false, 0.0, 400.0];
        yield 'refund' => ['refund', true, 400.0, 0.0];
        yield 'dispute' => ['dispute', true, 400.0, 0.0];
    }

    #[DataProvider('operations')]
    public function test_money_operations_of_one_user_at_the_same_instant_all_go_through(
        string $mode,
        bool $paid,
        float $before,
        float $after,
    ): void {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Money Race';
        $user->email = 'phpunit_money_race_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0;
        $user->save();

        try {
            $jobs = [];
            for ($i = 0; $i < self::WORKERS; $i++) {
                $tx = 'phpunit-mr-' . bin2hex(random_bytes(5));
                db()
                    ->insert('payment_invoices')
                    ->values([
                        'gateway' => 'phpunit',
                        'transaction_id' => $tx,
                        'amount' => 100,
                        'original_amount' => 100,
                        'is_paid' => $paid ? 1 : 0,
                        'paid_at' => $paid ? new DateTimeImmutable() : null,
                        'user_id' => $user->id,
                        'created_at' => new DateTimeImmutable(),
                    ])
                    ->run();
                if ($paid) {
                    $invoiceId = (int) db()
                        ->select('id')
                        ->from('payment_invoices')
                        ->where('transaction_id', $tx)
                        ->run()
                        ->fetchColumn();
                    user()->topup(100.0, $user, 'payment', null, BalanceHistoryMeta::make()->invoiceId($invoiceId));
                }
                $jobs[] = [$mode, $tx];
            }
            self::assertSame($before, $this->balance($user->id));

            $results = $this->race($jobs);

            self::assertSame(array_fill(0, self::WORKERS, 'ok'), $results, implode(' | ', $results));
            self::assertSame($after, $this->balance($user->id));
        } finally {
            foreach (['payment_chargebacks', 'balance_histories', 'payment_invoices', 'user_blocks'] as $table) {
                db()->delete($table, ['user_id' => $user->id])->run();
            }
            db()->delete('users', ['id' => $user->id])->run();
        }
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    /**
     * @param list<array{string, string}> $jobs [mode, transactionId]
     * @return list<string>
     */
    private function race(array $jobs): array
    {
        $startAt = (string) ( microtime(true) + 1.5 );
        $procs = [];
        $pipes = [];

        foreach ($jobs as $i => $args) {
            $procs[$i] = proc_open(
                array_merge([PHP_BINARY, __DIR__ . '/Fixtures/payment-race-worker.php', $startAt], $args),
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
}
