<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Players;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\Surfaces\AccountHistoryProvider;
use Flute\Core\Players\Values\HistoryCursor;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Events sharing the second a page ends on are shown once, on one page or the next. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AccountHistoryCursorTest extends IntegrationTestCase
{
    public function test_a_page_boundary_inside_one_second_loses_and_repeats_nothing(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit History Cursor';
        $user->saveOrFail();
        $player = $app->get(PlayerAccountLinker::class)->link($user);
        self::assertInstanceOf(Player::class, $player);
        $at = new DateTimeImmutable('2020-01-01 10:00:00');

        try {
            foreach ([1, 2, 3] as $n) {
                $row = new BalanceHistory();
                $row->user = $user;
                $row->amount = (float) $n;
                $row->balanceAfter = (float) $n;
                $row->createdAt = $at;
                $row->saveOrFail();
            }

            $history = new AccountHistoryProvider();
            $shown = [];
            $cursor = null;
            for ($page = 0; $page < 5; $page++) {
                $answer = $history->events($player, new HistoryCursor($cursor, 2));
                foreach ($answer->events as $event) {
                    $shown[] = $event->id;
                }
                $cursor = $answer->nextCursor;
                if ($cursor === null) {
                    break;
                }
            }

            $balance = array_values(array_filter($shown, static fn(string $id): bool => str_starts_with(
                $id,
                'account.balance:',
            )));
            self::assertCount(3, $balance);
            self::assertSame($balance, array_values(array_unique($balance)));
        } finally {
            db()->delete('balance_histories')->where('user_id', $user->id)->run();
            $player->delete();
            $user->delete();
        }
    }
}
