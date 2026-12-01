<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Concerns;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Servers\Events\CommandDeliveryFinished;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Delivery endings outside a plugin ack: expiry, lapsed claims, cancel, retry.
 */
trait FinishesDeliveries
{
    /**
     * Put a failed or expired delivery back in the queue with fresh attempts and
     * the lifetime it was queued with.
     */
    public function retry(int $id): bool
    {
        $db = db();
        $row = $db->select('created_at', 'expires_at')->from(self::TABLE)->where('id', $id)->run()->fetch();
        if (!is_array($row)) {
            return false;
        }

        $now = new DateTimeImmutable();
        $timezone = $db->getDriver()->getTimezone();
        $lifetime = $row['expires_at'] !== null
            ? max(
                60,
                ( new DateTimeImmutable((string) $row['expires_at'], $timezone) )->getTimestamp()
                - ( new DateTimeImmutable((string) $row['created_at'], $timezone) )->getTimestamp(),
            )
            : null;

        return (
            db()
                ->update(self::TABLE, [
                    'status' => CommandDelivery::STATUS_PENDING,
                    'attempts' => 0,
                    'claim_token' => null,
                    'claimed_at' => null,
                    'executed_at' => null,
                    'not_before' => null,
                    'last_error' => null,
                    'expires_at' => $lifetime !== null ? ElapsedTime::shift($now, $lifetime) : null,
                    'updated_at' => $now,
                ])
                ->where('id', $id)
                ->where(
                    'status',
                    'in',
                    new Parameter([
                        CommandDelivery::STATUS_FAILED,
                        CommandDelivery::STATUS_EXPIRED,
                    ]),
                )
                ->run() === 1
        );
    }

    /** Withdraw a delivery nobody claimed yet. */
    public function cancel(int $id): bool
    {
        return $this->finish(
            $id,
            CommandDelivery::STATUS_PENDING,
            CommandDelivery::STATUS_EXPIRED,
            self::REASON_CANCELLED,
        );
    }

    /**
     * Run a pending delivery inside this request — the path of a server nobody will
     * claim it for. The conditional claim lets exactly one caller run it; what `$run`
     * throws becomes `failed` with its message. Null = the row was not pending.
     *
     * @param callable(array<string, mixed>): void $run gets the claimed row
     * @return array<string, mixed>|null the row as it ended
     */
    public function runNow(int $id, callable $run): ?array
    {
        $now = new DateTimeImmutable();
        $claimed = db()
            ->update(self::TABLE, [
                'status' => CommandDelivery::STATUS_CLAIMED,
                'claimed_at' => $now,
                'attempts' => new Fragment('attempts + 1'),
                'updated_at' => $now,
            ])
            ->where('id', $id)
            ->where('status', CommandDelivery::STATUS_PENDING)
            ->run();
        $row = $claimed === 1 ? db()->select()->from(self::TABLE)->where('id', $id)->run()->fetch() : null;
        if (!is_array($row)) {
            return null;
        }

        try {
            $run($row);
            $error = null;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500) ?: 'failed';
        }

        $now = new DateTimeImmutable();
        $end = [
            'status' => $error === null ? CommandDelivery::STATUS_DONE : CommandDelivery::STATUS_FAILED,
            'last_error' => $error,
            'executed_at' => $error === null ? $now : null,
            'claimed_at' => null,
            'updated_at' => $now,
        ];
        db()->update(self::TABLE, $end, ['id' => $id])->run();
        $this->announce($end + $row);

        return $end + $row;
    }

    /** Pending rows whose `expires_at` passed become `expired`. */
    public function expireDue(?int $serverId = null): int
    {
        $due = db()
            ->select('id')
            ->from(self::TABLE)
            ->where('status', CommandDelivery::STATUS_PENDING)
            ->where('expires_at', '<=', new DateTimeImmutable());

        if ($serverId !== null) {
            $due->where('server_id', $serverId);
        }

        $expired = 0;
        foreach ($due->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $expired += (int) $this->finish(
                (int) $id,
                CommandDelivery::STATUS_PENDING,
                CommandDelivery::STATUS_EXPIRED,
                self::REASON_EXPIRED,
            );
        }

        return $expired;
    }

    /**
     * Claims never acked lapse back to pending (or fail when out of attempts), so
     * a plugin crash mid-batch does not strand commands. Returns rows touched.
     */
    public function sweepStale(DateTimeImmutable $claimedBefore): int
    {
        $stale = static fn() => db()
            ->select('id')
            ->from(self::TABLE)
            ->where('status', CommandDelivery::STATUS_CLAIMED)
            ->where('claimed_at', '<=', $claimedBefore);

        $failed = 0;
        foreach ($stale()->where('attempts', '>=', new Fragment('max_attempts'))->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $failed += (int) $this->finish(
                (int) $id,
                CommandDelivery::STATUS_CLAIMED,
                CommandDelivery::STATUS_FAILED,
                self::REASON_CLAIM_LAPSED,
            );
        }

        $requeued = db()
            ->update(self::TABLE, [
                'status' => CommandDelivery::STATUS_PENDING,
                'claim_token' => null,
                'claimed_at' => null,
                'updated_at' => new DateTimeImmutable(),
            ])
            ->where('status', CommandDelivery::STATUS_CLAIMED)
            ->where('claimed_at', '<=', $claimedBefore)
            ->run();

        return $failed + $requeued + $this->expireDue();
    }

    /**
     * Move one row $from → $to; whoever wins the conditional UPDATE announces it,
     * so two processes sweeping the same row never announce twice.
     */
    private function finish(int $id, string $from, string $to, string $reason): bool
    {
        $changed = db()
            ->update(self::TABLE, [
                'status' => $to,
                'last_error' => $reason,
                'claim_token' => null,
                'claimed_at' => null,
                'updated_at' => new DateTimeImmutable(),
            ])
            ->where('id', $id)
            ->where('status', $from)
            ->run();

        if ($changed !== 1) {
            return false;
        }

        $row = db()->select()->from(self::TABLE)->where('id', $id)->run()->fetch();
        if (is_array($row)) {
            $this->announce($row);
        }

        return true;
    }

    /** @param array<string, mixed> $row */
    private function announce(array $row): void
    {
        try {
            events()->dispatch(
                new CommandDeliveryFinished(
                    (int) $row['id'],
                    (int) $row['server_id'],
                    (string) $row['source_module'],
                    isset($row['dedupe_key']) ? (string) $row['dedupe_key'] : null,
                    $row['kind'] === CommandDelivery::KIND_ACTION
                        ? (string) $row['command']
                        : CommandDelivery::KIND_RAW,
                    (string) $row['status'],
                    isset($row['last_error']) ? (string) $row['last_error'] : null,
                    isset($row['player_id']) ? (int) $row['player_id'] : null,
                ),
                CommandDeliveryFinished::NAME,
            );
        } catch (Throwable $e) {
            // A listener must not turn a committed status into a failed request.
            logs()->warning('gamelink.delivery.listener_failed', ['id' => $row['id'], 'error' => $e->getMessage()]);
        }
    }
}
