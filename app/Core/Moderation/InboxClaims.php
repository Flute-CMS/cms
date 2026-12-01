<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Values\ClaimSet;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Who is working which queue record. A claim tells colleagues the record is being looked
 * at; it never locks it — anyone with the source's permission may still open and decide.
 * A claim nobody looked at for the configured time no longer counts.
 */
final class InboxClaims
{
    /** Ids of the core's own record actions, on the inbox action surface beside the source's. */
    public const TAKE = 'staff.claim';
    public const RELEASE = 'staff.release';
    public const TAKE_OVER = 'staff.takeover';

    private const TABLE = 'inbox_claims';

    private const TOUCH_EVERY = 60;

    public function __construct(
        private readonly InboxHistory $history,
    ) {
    }

    public static function action(string $id): QuickAction
    {
        return match ($id) {
            self::RELEASE => new QuickAction($id, 'staff.claim.release'),
            self::TAKE_OVER => new QuickAction($id, 'staff.claim.take_over'),
            default => new QuickAction(self::TAKE, 'staff.claim.take', 'tb.outline.hand-grab'),
        };
    }

    /**
     * Takes the record for the user. With `$force` it is taken over from whoever holds it.
     *
     * @throws ClaimTaken when someone else got there first
     */
    public function take(string $source, string $id, int $userId, bool $force = false): void
    {
        $now = new DateTimeImmutable();
        db()->delete(self::TABLE)->where('touched_at', '<', $this->cutoff($now))->run();
        $taken = $force && db()->delete(self::TABLE)->where('source', $source)->where('item_id', $id)->run() > 0;

        try {
            db()
                ->insert(self::TABLE)
                ->values([
                    'source' => $source,
                    'item_id' => $id,
                    'user_id' => $userId,
                    'claimed_at' => $now,
                    'touched_at' => $now,
                ])
                ->run();
            $this->history->record($source, $id, $taken ? InboxHistory::TAKEN_OVER : InboxHistory::TAKEN, $userId);
        } catch (ConstrainException) {
            $holder = $this->active()->holder($source, $id);
            if ($holder !== null && $holder !== $userId) {
                throw new ClaimTaken($holder);
            }
        }
    }

    /** Frees the record; with `$userId` only when that user holds it. Never fails the caller. */
    public function release(string $source, string $id, ?int $userId = null): void
    {
        try {
            $delete = db()->delete(self::TABLE)->where('source', $source)->where('item_id', $id);
            if ($userId !== null) {
                $delete->where('user_id', $userId);
            }
            if ($delete->run() > 0 && $userId !== null) {
                $this->history->record($source, $id, InboxHistory::RELEASED, $userId);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a claim left behind expires on its own
        }
    }

    /**
     * ponytail: reads every live claim — a handful per moderator; narrow it by source
     * when a site keeps thousands of records in work at once.
     */
    public function active(): ClaimSet
    {
        $holders = [];
        $touched = [];
        $rows = db()
            ->select('source', 'item_id', 'user_id', 'touched_at')
            ->from(self::TABLE)
            ->where('touched_at', '>=', $this->cutoff(new DateTimeImmutable()))
            ->fetchAll();
        foreach ($rows as $row) {
            $holders[(string) $row['source']][(string) $row['item_id']] = (int) $row['user_id'];
            $touched[(string) $row['source']][(string) $row['item_id']] = PresenceLedger::ts($row['touched_at']);
        }

        return new ClaimSet($holders, $touched);
    }

    /** The holder looked at the record: it stays theirs for another stretch. Written once a minute at most. */
    public function touch(ClaimSet $claims, string $source, string $id, int $userId): void
    {
        $last = $claims->touchedAt($source, $id);
        if ($claims->holder($source, $id) !== $userId || $last !== null && ( time() - $last ) < self::TOUCH_EVERY) {
            return;
        }

        db()
            ->update(self::TABLE, ['touched_at' => new DateTimeImmutable()])
            ->where('source', $source)
            ->where('item_id', $id)
            ->where('user_id', $userId)
            ->run();
    }

    /**
     * @param list<int> $userIds
     * @return array<int, array{name: string, src: string}>
     */
    public function people(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $people = [];
        foreach (User::query()->where('id', 'IN', new Parameter($userIds))->fetchAll() as $user) {
            if ($user instanceof User) {
                $people[$user->id] = ['name' => (string) $user->name, 'src' => $user->getAvatarUrl()];
            }
        }

        return $people;
    }

    private function cutoff(DateTimeImmutable $now): DateTimeImmutable
    {
        return ElapsedTime::shift($now, -max(1, (int) config('moderation.claim_ttl_minutes', 30)) * 60);
    }
}
