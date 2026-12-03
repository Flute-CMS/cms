<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Concerns\FinishesDeliveries;
use Flute\Core\Support\ElapsedTime;
use InvalidArgumentException;
use Throwable;

/**
 * GameLink delivery queue. Delivery is at-least-once: the plugin claims rows in its heartbeat and acks each one.
 *
 * Claim and ack run on the DBAL, never on cached entities: a claim is one
 * conditional UPDATE (`status = 'pending'` in the WHERE), so two concurrent claims
 * can never hand out the same row, and an ack locks its row before deciding.
 *
 * Each row that reaches done / failed / expired announces it once, after its status is committed.
 */
final class CommandDeliveryQueue
{
    use FinishesDeliveries;

    public const ACK_DONE = 'done';
    public const ACK_FAILED = 'failed';
    public const ACK_DEFERRED = 'deferred';
    public const IGNORED = 'ignored';

    /** Failure reasons that never retry. */
    private const TERMINAL_REASONS = ['unsupported_action', 'expired', 'invalid_args'];

    public const REASON_CANCELLED = 'cancelled';
    public const REASON_EXPIRED = 'expired';
    public const REASON_CLAIM_LAPSED = 'claim lapsed after max attempts';

    private const DEDUPE_KEY_MAX = 96;

    private const TABLE = 'command_deliveries';

    private const DEFAULT_CLAIM_BATCH = 20;

    public function enqueue(
        int $serverId,
        string $command,
        string $sourceModule,
        ?int $playerId = null,
        int $maxAttempts = 3,
    ): CommandDelivery {
        return $this->enqueueCommand(
            $serverId,
            $command,
            $sourceModule,
            maxAttempts: $maxAttempts,
            playerId: $playerId,
        );
    }

    /**
     * Queue a raw console command. Placeholders ({player}, {steamid}, …) are
     * substituted at delivery time from $player / $playerName.
     */
    public function enqueueCommand(
        int $serverId,
        string $command,
        string $source,
        ?IdentityRef $player = null,
        ?string $playerName = null,
        bool $requireOnline = false,
        ?DateTimeImmutable $notBefore = null,
        ?DateTimeImmutable $expiresAt = null,
        int $delay = 0,
        int $maxAttempts = 3,
        ?int $playerId = null,
        ?string $dedupeKey = null,
    ): CommandDelivery {
        if (trim($command) === '') {
            throw new InvalidArgumentException('Command must not be empty.');
        }

        $delivery = $this->make($serverId, $source, $player, $playerName, $requireOnline, $notBefore, $expiresAt);
        $delivery->kind = CommandDelivery::KIND_RAW;
        $delivery->command = $command;
        $delivery->payload = $delay > 0 ? ['delay' => $delay] : null;

        return $this->store($delivery, $maxAttempts, $playerId, $dedupeKey);
    }

    /**
     * Queue a structured action from the protocol vocabulary (`group.add`,
     * `notify.player`, …). The plugin answers `unsupported_action` if it lacks it.
     * A repeated $dedupeKey of the same server and source answers the row already
     * queued, whatever its status — {@see retry()} is how a finished one runs again.
     *
     * @param array<string, mixed> $args
     */
    public function enqueueAction(
        int $serverId,
        string $action,
        array $args,
        string $source,
        ?IdentityRef $player = null,
        ?string $playerName = null,
        bool $requireOnline = false,
        ?DateTimeImmutable $notBefore = null,
        ?DateTimeImmutable $expiresAt = null,
        int $delay = 0,
        int $maxAttempts = 3,
        ?int $playerId = null,
        ?string $dedupeKey = null,
    ): CommandDelivery {
        if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $action)) {
            throw new InvalidArgumentException("Invalid action name '{$action}'.");
        }

        $delivery = $this->make($serverId, $source, $player, $playerName, $requireOnline, $notBefore, $expiresAt);
        $delivery->kind = CommandDelivery::KIND_ACTION;
        $delivery->command = $action;
        $delivery->payload = ['args' => $args] + ( $delay > 0 ? ['delay' => $delay] : [] );

        return $this->store($delivery, $maxAttempts, $playerId, $dedupeKey);
    }

    public function find(int $serverId, string $source, string $dedupeKey): ?CommandDelivery
    {
        return CommandDelivery::findOne([
            'server_id' => $serverId,
            'source_module' => mb_substr($source, 0, 64),
            'dedupe_key' => $dedupeKey,
        ]);
    }

    /**
     * Atomically move up to $limit deliverable rows to `claimed` under one fresh
     * claim token. Rows with `require_online` are only deliverable while their
     * identity value is in $online (the server's last heartbeat).
     *
     * @param list<string> $online identity values currently on the server
     * @return list<array<string, mixed>> raw claimed rows, oldest first
     */
    public function claimBatch(int $serverId, int $limit = self::DEFAULT_CLAIM_BATCH, array $online = []): array
    {
        $limit = max(1, min(100, $limit));
        $now = new DateTimeImmutable();

        $this->expireDue($serverId);

        $select = db()
            ->select('id')
            ->from(self::TABLE)
            ->where('server_id', $serverId)
            ->where('status', CommandDelivery::STATUS_PENDING)
            ->where(static fn($q) => $q->where('not_before', null)->orWhere('not_before', '<=', $now))
            ->where(static fn($q) => $q->where('expires_at', null)->orWhere('expires_at', '>', $now));

        $online = array_values(array_unique(array_filter($online, 'is_string')));
        if ($online === []) {
            $select->where('require_online', false);
        } else {
            $select->where(static fn($q) => $q->where('require_online', false)->orWhere(
                'identity_value',
                'in',
                new Parameter($online),
            ));
        }

        $ids = array_map(
            'intval',
            $select
                ->orderBy('id', 'ASC')
                ->limit($limit)
                ->fetchAll(\PDO::FETCH_COLUMN),
        );
        if ($ids === []) {
            return [];
        }

        $token = bin2hex(random_bytes(16));
        db()
            ->update(self::TABLE, [
                'status' => CommandDelivery::STATUS_CLAIMED,
                'claim_token' => $token,
                'attempts' => new Fragment('attempts + 1'),
                'claimed_at' => $now,
                'updated_at' => $now,
            ])
            ->where('id', 'in', new Parameter($ids))
            ->where('status', CommandDelivery::STATUS_PENDING)
            ->run();

        return db()
            ->select()
            ->from(self::TABLE)
            ->where('claim_token', $token)
            ->where('status', CommandDelivery::STATUS_CLAIMED)
            ->orderBy('id', 'ASC')
            ->fetchAll();
    }

    /**
     * Apply one plugin ack. Idempotent: a repeated ack of a finished command
     * answers the finished state. Returns the command's state after the ack, or
     * {@see IGNORED} for an unknown id, another server's id or a stale token.
     */
    public function ack(
        int $serverId,
        int $id,
        string $claimToken,
        string $status,
        string $reason = '',
        int $retryIn = 0,
    ): string {
        if ($id <= 0 || !in_array($status, [self::ACK_DONE, self::ACK_FAILED, self::ACK_DEFERRED], true)) {
            return self::IGNORED;
        }

        $reason = mb_substr($reason, 0, 500);
        $now = new DateTimeImmutable();
        $database = db();
        $database->begin();

        try {
            $row = $database
                ->select()
                ->from(self::TABLE)
                ->where('id', $id)
                ->where('server_id', $serverId)
                ->forUpdate()
                ->run()
                ->fetch();

            if (!is_array($row)) {
                $database->commit();

                return self::IGNORED;
            }

            $current = (string) $row['status'];
            $live =
                $current === CommandDelivery::STATUS_CLAIMED
                && is_string($row['claim_token'])
                && hash_equals($row['claim_token'], $claimToken);

            if (!$live) {
                $database->commit();

                return in_array(
                    $current,
                    [
                        CommandDelivery::STATUS_DONE,
                        CommandDelivery::STATUS_FAILED,
                        CommandDelivery::STATUS_EXPIRED,
                    ],
                    true,
                )
                    ? $current
                    : self::IGNORED;
            }

            $values = ['claim_token' => null, 'updated_at' => $now];

            if ($status === self::ACK_DONE) {
                $values += [
                    'status' => CommandDelivery::STATUS_DONE,
                    'executed_at' => $now,
                    'last_error' => null,
                ];
            } elseif ($status === self::ACK_DEFERRED) {
                $values += [
                    'status' => CommandDelivery::STATUS_PENDING,
                    'attempts' => max(0, (int) $row['attempts'] - 1),
                    'claimed_at' => null,
                    'not_before' => $retryIn > 0 ? ElapsedTime::shift($now, min($retryIn, 86400)) : null,
                    'last_error' => $reason !== '' ? $reason : null,
                ];
            } else {
                $terminal =
                    in_array($reason, self::TERMINAL_REASONS, true)
                    || (int) $row['attempts'] >= (int) $row['max_attempts'];
                $values += [
                    'status' => $terminal ? CommandDelivery::STATUS_FAILED : CommandDelivery::STATUS_PENDING,
                    'claimed_at' => null,
                    'last_error' => $reason !== '' ? $reason : 'failed',
                ];
            }

            $database->update(self::TABLE, $values, ['id' => $id])->run();
            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        if ($values['status'] !== CommandDelivery::STATUS_PENDING) {
            $this->announce($values + $row);
        }

        return (string) $values['status'];
    }

    public function confirm(int $id, string $claimToken, int $expectedServerId): bool
    {
        return $this->ack($expectedServerId, $id, $claimToken, self::ACK_DONE) === CommandDelivery::STATUS_DONE;
    }

    public function fail(int $id, string $claimToken, string $error, int $expectedServerId): ?string
    {
        $status = $this->ack($expectedServerId, $id, $claimToken, self::ACK_FAILED, $error);

        return $status === self::IGNORED ? null : $status;
    }

    public function status(int $id): ?string
    {
        $status = db()->select('status')->from(self::TABLE)->where('id', $id)->run()->fetchColumn();

        return is_string($status) ? $status : null;
    }

    public function hasPending(int $serverId): bool
    {
        return (
            db()
                ->select('id')
                ->from(self::TABLE)
                ->where('server_id', $serverId)
                ->where('status', CommandDelivery::STATUS_PENDING)
                ->limit(1)
                ->run()
                ->fetchColumn() !== false
        );
    }

    private function make(
        int $serverId,
        string $source,
        ?IdentityRef $player,
        ?string $playerName,
        bool $requireOnline,
        ?DateTimeImmutable $notBefore,
        ?DateTimeImmutable $expiresAt,
    ): CommandDelivery {
        if ($player !== null) {
            $player = app(LinkIdentity::class)->tryParse([
                'type' => $player->type,
                'value' => $player->value,
            ]) ?? throw new InvalidArgumentException("Invalid {$player->type} identity.");
        }

        if ($requireOnline && $player === null) {
            throw new InvalidArgumentException('require_online needs a player identity.');
        }

        $delivery = new CommandDelivery();
        $delivery->server_id = $serverId;
        $delivery->source_module = mb_substr($source, 0, 64);
        $delivery->identity_type = $player?->type;
        $delivery->identity_value = $player?->value;
        $delivery->player_name = $playerName !== null ? mb_substr($playerName, 0, 64) : null;
        $delivery->require_online = $requireOnline;
        $delivery->notBefore = $notBefore;
        $delivery->expiresAt = $expiresAt;
        $delivery->status = CommandDelivery::STATUS_PENDING;
        $delivery->attempts = 0;

        return $delivery;
    }

    private function store(
        CommandDelivery $delivery,
        int $maxAttempts,
        ?int $playerId,
        ?string $dedupeKey,
    ): CommandDelivery {
        if ($dedupeKey !== null && ( $dedupeKey === '' || strlen($dedupeKey) > self::DEDUPE_KEY_MAX )) {
            throw new InvalidArgumentException('Dedupe key must be 1–' . self::DEDUPE_KEY_MAX . ' bytes.');
        }

        $delivery->max_attempts = max(1, $maxAttempts);
        $delivery->player_id = $playerId;
        $delivery->dedupe_key = $dedupeKey;

        if ($dedupeKey === null) {
            $delivery->saveOrFail();

            return $delivery;
        }

        $existing = $this->find($delivery->server_id, $delivery->source_module, $dedupeKey);
        if ($existing !== null) {
            return $existing;
        }

        // The unique index decides a race, not a lookup: the loser reads the winner's row.
        try {
            $delivery->saveOrFail();
        } catch (ConstrainException $e) {
            return $this->find($delivery->server_id, $delivery->source_module, $dedupeKey) ?? throw $e;
        }

        return $delivery;
    }
}
