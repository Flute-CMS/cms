<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use DateTimeImmutable;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\PlayerMerge;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Events\PlayerMerged;
use Flute\Core\Players\Events\PlayerUnmerged;
use Flute\Core\Players\Presence\PresenceMerge;
use InvalidArgumentException;
use RuntimeException;

/**
 * Merge and unmerge of player identities; the winner keeps data created after the merge.
 *
 * Uses the explicit db()->begin()/commit() idiom (as HandlesUserBalance does),
 * NOT ActiveRecord::transact() — transact defers every save until after the
 * callback, so mid-flow reads (fresh PK for the snapshot row) never see them.
 */
final class PlayerMergeService
{
    public function merge(Player $winner, Player $loser, ?User $actor = null): PlayerMerge
    {
        if (!isset($winner->id) || !isset($loser->id) || $winner->id === $loser->id) {
            throw new InvalidArgumentException('Merge requires two different persisted players.');
        }

        $database = db();
        $database->begin();

        try {
            $identities = PlayerIdentity::findAll(['player_id' => $loser->id]);

            $movedIds = [];
            foreach ($identities as $identity) {
                $identity->player = $winner;
                $identity->saveOrFail();
                PlayerService::identityChanged();
                $movedIds[] = $identity->id;
            }

            $merge = new PlayerMerge();
            $merge->winnerId = $winner->id;
            $merge->loserId = $loser->id;
            $merge->actorId = $actor?->id;
            $merge->snapshot = [
                'loser' => [
                    'name' => $loser->name,
                    'created_at' => $loser->createdAt->format(DATE_ATOM),
                    'last_seen_at' => $loser->lastSeenAt?->format(DATE_ATOM),
                ],
                'identity_ids' => $movedIds,
                'presence' => app(PresenceMerge::class)->merge($winner->id, $loser->id),
            ];
            $merge->saveOrFail();

            $this->audit($actor, 'players.merge', (string) $winner->id, [
                'winner_id' => $winner->id,
                'loser_id' => $loser->id,
                'merge_id' => $merge->id,
                'moved_identities' => $movedIds,
            ]);

            PlayerService::forgetLinkedUsers();
            events()->dispatch(new PlayerMerged($winner->id, $loser->id, $merge->id), PlayerMerged::NAME);

            $loser->deleteOrFail();

            $database->commit();

            return $merge;
        } catch (\Throwable $e) {
            $database->rollback();

            throw $e;
        }
    }

    public function unmerge(PlayerMerge $merge, ?User $actor = null): Player
    {
        if ($merge->undoneAt !== null) {
            throw new RuntimeException(sprintf('Merge #%d is already undone.', $merge->id));
        }

        $database = db();
        $database->begin();

        try {
            $snapshot = $merge->snapshot;
            $loserData = (array) ( $snapshot['loser'] ?? [] );
            $identityIds = array_map('intval', (array) ( $snapshot['identity_ids'] ?? [] ));

            $restored = new Player();
            $restored->name = isset($loserData['name']) ? (string) $loserData['name'] : null;
            if (!empty($loserData['created_at'])) {
                $restored->createdAt = new DateTimeImmutable((string) $loserData['created_at']);
            }
            if (!empty($loserData['last_seen_at'])) {
                $restored->lastSeenAt = new DateTimeImmutable((string) $loserData['last_seen_at']);
            }
            $restored->saveOrFail();

            $returned = [];
            foreach ($identityIds as $identityId) {
                $identity = PlayerIdentity::findByPK($identityId);
                if ($identity === null || $identity->player->id !== $merge->winnerId) {
                    continue;
                }
                $identity->player = $restored;
                $identity->saveOrFail();
                PlayerService::identityChanged();
                $returned[] = $identityId;
            }

            app(PresenceMerge::class)->unmerge(
                $merge->winnerId,
                $restored->id,
                (array) ( $snapshot['presence'] ?? [] ),
            );

            $merge->undoneAt = new DateTimeImmutable();
            $merge->saveOrFail();

            $this->audit($actor, 'players.unmerge', (string) $merge->winnerId, [
                'winner_id' => $merge->winnerId,
                'restored_id' => $restored->id,
                'merge_id' => $merge->id,
                'returned_identities' => $returned,
            ]);

            PlayerService::forgetLinkedUsers();
            events()->dispatch(new PlayerUnmerged($merge->winnerId, $restored->id, $merge->id), PlayerUnmerged::NAME);

            $database->commit();

            return $restored;
        } catch (\Throwable $e) {
            $database->rollback();

            throw $e;
        }
    }

    private function audit(?User $actor, string $action, string $entityId, array $payload): void
    {
        $log = new AuditLog();
        $log->actor = $actor;
        $log->action = $action;
        $log->entity = 'player';
        $log->entityId = $entityId;
        $log->payload = $payload;
        $log->saveOrFail();
    }
}
