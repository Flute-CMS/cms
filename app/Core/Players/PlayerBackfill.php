<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;

/**
 * Gives every site account a player via {@see PlayerAccountLinker}: idempotent, so it may re-run after failures.
 * `users` stays the auth source of truth: the player references it, never absorbs it.
 */
final class PlayerBackfill
{
    private const BATCH = 200;

    public function __construct(
        private readonly PlayerAccountLinker $linker,
    ) {
    }

    /** @return array{created: int, skipped: int} */
    public function run(?callable $onProgress = null): array
    {
        $created = 0;
        $skipped = 0;
        $offset = 0;

        while (true) {
            /** @var list<User> $users */
            $users = User::query()->orderBy('id')->offset($offset)->limit(self::BATCH)->fetchAll();

            if ($users === []) {
                break;
            }

            foreach ($users as $user) {
                if ($user->isTemporary()) {
                    $skipped++;

                    continue;
                }

                $player = $this->linker->link($user);
                if ($player === null) {
                    $skipped++;

                    continue;
                }

                // A player is as old as the oldest thing it is made of.
                if (isset($user->createdAt) && $player->createdAt > $user->createdAt) {
                    $player->createdAt = DateTimeImmutable::createFromInterface($user->createdAt);
                    $player->save();
                }

                $created++;
            }

            $offset += self::BATCH;
            // A run over every account must not keep every account in memory.
            orm()->getHeap()->clean();

            if ($onProgress !== null) {
                $onProgress($created, $skipped);
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }
}
