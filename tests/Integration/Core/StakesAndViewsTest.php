<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Discussion\Views;
use Flute\Core\Stakes\Purse;
use Flute\Core\Stakes\Stakes;
use Flute\Tests\Support\IntegrationTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StakesAndViewsTest extends IntegrationTestCase
{
    private const SOURCE = 'phpunit';

    public function test_a_settled_group_pays_the_winner_the_pot_less_the_fee_once(): void
    {
        [$stakes, $purse] = $this->stakes();
        $later = new DateTimeImmutable('+1 hour');

        db()->transaction(static function () use ($stakes, $later): void {
            $stakes->hold('phpunit.purse', 1, 100, self::SOURCE, 'g1:a', 'g1', $later);
            $stakes->hold('phpunit.purse', 1, 100, self::SOURCE, 'g1:a', 'g1', $later);
            $stakes->hold('phpunit.purse', 2, 100, self::SOURCE, 'g1:b', 'g1', $later);
        });
        self::assertSame([1 => 900, 2 => 900], $purse->balance);
        self::assertSame(100, $stakes->frozen('phpunit.purse', 1));

        db()->transaction(static fn() => $stakes->settle(self::SOURCE, 'g1', [2 => 190]));
        db()->transaction(static fn() => $stakes->settle(self::SOURCE, 'g1', [2 => 190]));
        self::assertSame([1 => 900, 2 => 1090], $purse->balance);
        self::assertSame(0, $stakes->frozen('phpunit.purse', 1));
        self::assertSame(['settled', 'settled'], array_column($stakes->holds(self::SOURCE, 'g1'), 'status'));

        db()->transaction(static function () use ($stakes, $later): void {
            $stakes->hold('phpunit.purse', 1, 50, self::SOURCE, 'g7:a', 'g7', $later);
            $stakes->hold('phpunit.purse', 2, 50, self::SOURCE, 'g7:b', 'g7', $later);
        });
        $refused = null;
        try {
            db()->transaction(static fn() => $stakes->settle(self::SOURCE, 'g7', [1 => 45], 5));
        } catch (LogicException $e) {
            $refused = $e;
        }
        self::assertInstanceOf(
            LogicException::class,
            $refused,
            'A settlement short of the pot went through with its fee named.',
        );
        self::assertSame('The settlement of phpunit:g7 does not fit its stakes.', $refused->getMessage());
        db()->transaction(static fn() => $stakes->settle(self::SOURCE, 'g7', [1 => 95], 5));
        self::assertSame([1 => 945, 2 => 1040], $purse->balance);

        $this->expectException(LogicException::class);
        db()->transaction(static function () use ($stakes, $later): void {
            $stakes->hold('phpunit.purse', 1, 50, self::SOURCE, 'g2:a', 'g2', $later);
            $stakes->settle(self::SOURCE, 'g2', [1 => 51]);
        });
    }

    public function test_a_called_off_or_overdue_group_goes_back_whole_and_a_short_owner_holds_nothing(): void
    {
        [$stakes, $purse] = $this->stakes();

        db()->transaction(static function () use ($stakes): void {
            $stakes->hold('phpunit.purse', 1, 300, self::SOURCE, 'g3:a', 'g3', new DateTimeImmutable('+1 hour'));
            $stakes->hold('phpunit.purse', 2, 200, self::SOURCE, 'g4:b', 'g4', new DateTimeImmutable('-1 minute'));
        });
        self::assertTrue(db()->transaction(static fn() => $stakes->release(self::SOURCE, 'g3:a', 'withdrawn')));
        self::assertFalse(db()->transaction(static fn() => $stakes->release(self::SOURCE, 'g3:a', 'withdrawn')));
        self::assertSame(0, db()->transaction(static fn() => $stakes->releaseGroup(self::SOURCE, 'g3', 'declined')));
        self::assertSame(0, db()->transaction(static fn() => $stakes->releaseGroup(self::SOURCE, 'g3', 'declined')));
        self::assertGreaterThanOrEqual(1, $stakes->expireDue());
        self::assertSame([1 => 1000, 2 => 1000], $purse->balance);
        self::assertSame('expired', $stakes->holds(self::SOURCE, 'g4')[0]['status']);

        $refused = null;
        try {
            db()->transaction(static fn() => $stakes->hold(
                'phpunit.purse',
                1,
                5000,
                self::SOURCE,
                'g5:a',
                'g5',
                new DateTimeImmutable('+1 hour'),
            ));
        } catch (RuntimeException $e) {
            $refused = $e;
        }
        self::assertInstanceOf(RuntimeException::class, $refused, 'A stake above the purse was held.');
        self::assertSame('short', $refused->getMessage());
        self::assertSame([1 => 1000, 2 => 1000], $purse->balance);
        self::assertSame([], $stakes->holds(self::SOURCE, 'g5'));

        $this->expectException(LogicException::class);
        $stakes->hold('phpunit.purse', 1, 1, self::SOURCE, 'g6:a', 'g6', new DateTimeImmutable('+1 hour'));
    }

    public function test_a_visitor_counts_once_per_object_in_the_window(): void
    {
        $this->bootApp();
        $views = app(Views::class);
        $views->purge('phpunit.thing', 7);
        $views->purge('phpunit.thing', 8);
        $visitor = 'v' . bin2hex(random_bytes(4));

        self::assertTrue($views->count('phpunit.thing', 7, $visitor));
        self::assertFalse($views->count('phpunit.thing', 7, $visitor));
        self::assertTrue($views->count('phpunit.thing', 7, $visitor . 'x'));
        self::assertTrue($views->count('phpunit.thing', 8, $visitor));
        self::assertSame(['7' => 2, '8' => 1], $views->counts('phpunit.thing', [7, 8, 9]));

        $views->purge('phpunit.thing', 7);
        self::assertSame(['8' => 1], $views->counts('phpunit.thing', [7, 8]));
        $views->purge('phpunit.thing', 8);
    }

    public function test_stakes_of_a_switched_off_purse_do_not_starve_the_expiry_batch(): void
    {
        [$stakes, $purse] = $this->stakes();
        $past = new DateTimeImmutable('-1 minute');
        db()
            ->insert('stakes')
            ->values([
                'purse' => 'phpunit.off',
                'owner_id' => 2,
                'amount' => 10,
                'payout' => 0,
                'status' => Stakes::HELD,
                'source' => self::SOURCE,
                'source_ref' => 'off:a',
                'group_ref' => 'off',
                'expires_at' => $past,
                'created_at' => $past,
            ])
            ->run();
        db()->transaction(static fn() => $stakes->hold('phpunit.purse', 1, 30, self::SOURCE, 'on:a', 'on', $past));

        self::assertSame(1, $stakes->expireDue(1));
        self::assertSame([1 => 1000, 2 => 1000], $purse->balance);
        self::assertSame(Stakes::HELD, $stakes->holds(self::SOURCE, 'off')[0]['status']);
    }

    /** @return array{Stakes, object} */
    private function stakes(): array
    {
        $this->bootApp();
        db()->delete('stakes', ['source' => self::SOURCE])->run();
        $purse = new class implements Purse {
            /** @var array<int, int> */
            public array $balance = [1 => 1000, 2 => 1000];

            /** @var array<string, true> */
            private array $done = [];

            public function take(int $owner, int $amount, string $ref): void
            {
                if (( $this->balance[$owner] ?? 0 ) < $amount) {
                    throw new RuntimeException('short');
                }
                $this->move($owner, -$amount, $ref);
            }

            public function give(int $owner, int $amount, string $ref): void
            {
                $this->move($owner, $amount, $ref);
            }

            private function move(int $owner, int $delta, string $ref): void
            {
                if (!isset($this->done[$ref])) {
                    $this->done[$ref] = true;
                    $this->balance[$owner] += $delta;
                }
            }
        };
        $stakes = new Stakes();
        $stakes->registerPurse('phpunit.purse', $purse);

        return [$stakes, $purse];
    }
}
