<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Players\Support\MergeCandidates;
use Flute\Admin\Packages\Players\Tables\PlayerCardTables;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The card's ban list and merge candidates read their related rows in one batch each. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerCardBatchQueriesTest extends IntegrationTestCase
{
    public function test_bans_name_who_issued_them_and_candidates_carry_their_steam_id(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $suffix = bin2hex(random_bytes(4));
        $rows = [];

        try {
            $admin = $this->user('phpunit_ban_admin_' . $suffix);
            $target = $this->user('phpunit_ban_target_' . $suffix);
            $rows[] = $admin;
            $rows[] = $target;
            foreach (['first', 'second'] as $reason) {
                $block = new UserBlock();
                $block->user = $target;
                $block->blockedBy = $admin;
                $block->reason = $reason;
                $block->blockedFrom = new \DateTimeImmutable();
                $block->save();
                $rows[] = $block;
            }

            $bans = [...PlayerCardTables::bans(User::findByPK($target->id) ?? $target)->getRows()];
            self::assertSame(['second', 'first'], array_column($bans, 'reason'), 'newest ban first');
            self::assertSame(['phpunit_ban_admin_' . $suffix], array_values(array_unique(array_column($bans, 'by'))));

            $name = 'phpunit_twin_' . $suffix;
            $winner = $this->player($name);
            $twin = $this->player($name);
            $rows[] = $winner;
            $rows[] = $twin;
            $identity = new PlayerIdentity();
            $identity->player = $twin;
            $identity->type = PlayerIdentity::TYPE_STEAM;
            $identity->externalRef = '7656119' . random_int(1_000_000_000, 9_999_999_999);
            $identity->save();
            array_unshift($rows, $identity);

            self::assertSame(
                [['id' => $twin->id, 'name' => $name, 'steam' => $identity->externalRef]],
                MergeCandidates::forPlayer($winner),
            );
        } finally {
            foreach (array_reverse($rows) as $row) {
                $row instanceof UserBlock || $row instanceof PlayerIdentity ? $row->delete() : null;
            }
            foreach ($rows as $row) {
                $row instanceof User || $row instanceof Player ? $row->delete() : null;
            }
        }
    }

    private function user(string $name): User
    {
        $user = new User();
        $user->name = $name;
        $user->email = $name . '@example.test';
        $user->save();

        return $user;
    }

    private function player(string $name): Player
    {
        $player = new Player();
        $player->name = $name;
        $player->save();

        return $player;
    }
}
