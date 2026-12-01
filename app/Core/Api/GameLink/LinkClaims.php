<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\LinkCode;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Two-step game link: `/link CODE` in game only *claims* the code; the account owner confirms or rejects it on the site.
 *
 * Every transition runs under a row lock on the code, so a claim links exactly one
 * identity and a confirm merges exactly once; repeating a transition is a no-op.
 */
final class LinkClaims
{
    public function __construct(
        private readonly LinkAccounts $accounts,
        private readonly LinkMergePreview $preview,
    ) {
    }

    /**
     * Claim a code typed in game. Same identity again → the same claim (idempotent).
     * Identity already on this account → the code is spent, nothing to confirm.
     * Identity on another account → the owner is told on the site, the game gets `already_linked`.
     */
    public function claim(IdentityRef $identity, string $name, string $code, ?Server $server = null): LinkCode
    {
        try {
            throttler()->throttle(['gamelink.link', $identity->type, $identity->value], 5, 60);
        } catch (TooManyRequestsException) {
            throw ApiException::tooManyRequests('Too many link attempts; wait a minute.');
        }

        $code = strtoupper(trim($code));
        if (!LinkAccounts::isCodeShaped($code)) {
            throw ApiException::linkCodeInvalid();
        }

        $name = mb_substr(trim($name), 0, 64);
        $conflict = false;
        $claim = $this->transition(['code' => $code], function (array $row) use (
            $identity,
            $name,
            $server,
            &$conflict,
        ): ?array {
            if ($row['used_at'] !== null || $row['rejected_at'] !== null || self::expired($row)) {
                throw ApiException::linkCodeInvalid();
            }

            if ($row['claimed_at'] !== null) {
                if ($row['identity_type'] === $identity->type && $row['identity_value'] === $identity->value) {
                    $conflict = (bool) $row['conflict'];

                    return null;
                }

                throw ApiException::linkCodeInvalid();
            }

            $user = User::findByPK((int) $row['user_id']);
            if (!$user instanceof User || $user->isTemporary()) {
                throw ApiException::linkCodeInvalid();
            }

            $now = new DateTimeImmutable();
            $owner = $this->accounts->userFor($identity);
            $conflict = $owner !== null && $owner->id !== $user->id;

            return [
                'identity_type' => $identity->type,
                'identity_value' => $identity->value,
                'identity_name' => $name !== '' ? $name : null,
                'server_id' => $server?->id,
                'preview' => $this->preview->build($identity, $server),
                'conflict' => $conflict,
                'claimedAt' => $now,
                // Already ours: nothing to confirm. Otherwise the owner gets a fresh TTL to answer.
                'usedAt' => $owner?->id === $user->id ? $now : null,
                'expiresAt' => ElapsedTime::shift($now, LinkAccounts::CODE_TTL),
            ];
        });

        if ($conflict) {
            throw ApiException::alreadyLinked();
        }

        return $claim;
    }

    /** The claim waiting for this account's answer, if any. */
    public function pendingFor(User $user): ?LinkCode
    {
        $code = LinkCode::query()
            ->where('user_id', $user->id)
            ->where('claimedAt', '!=', null)
            ->where('usedAt', null)
            ->where('rejectedAt', null)
            ->where('expiresAt', '>', new DateTimeImmutable())
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $code instanceof LinkCode ? $code : null;
    }

    /**
     * Owner confirms: the identity is attached and a game-only profile merges into
     * the account. Only the code's owner may do it; confirming twice is a no-op.
     *
     * @throws ApiException link_code_invalid (gone, expired, rejected, conflict) or already_linked (lost a race)
     */
    public function confirm(User $user, int $codeId): void
    {
        $done = false;
        $linked = null;
        $code = $this->transition(['id' => $codeId, 'user_id' => $user->id], function (array $row) use (
            $user,
            &$done,
            &$linked,
        ): ?array {
            if ($row['used_at'] !== null) {
                return null;
            }
            if (
                $row['claimed_at'] === null
                || $row['rejected_at'] !== null
                || $row['conflict']
                || self::expired($row)
            ) {
                throw ApiException::linkCodeInvalid();
            }

            $linked = $this->accounts->link($user, self::identity($row), (string) $row['identity_name']);
            $done = true;

            return ['usedAt' => new DateTimeImmutable()];
        });

        if ($linked !== null) {
            PlayerLinked::announce($linked);
        }
        if ($done) {
            $this->audit($user, 'gamelink.link_confirmed', $code);
            $this->tellGame($code, 'gamelink.game.confirmed', $user->locale);
        }
    }

    /** Owner says «not me» (or dismisses a conflict): the claim dies, the game is told. */
    public function reject(User $user, int $codeId): void
    {
        $done = false;
        $code = $this->transition(['id' => $codeId, 'user_id' => $user->id], static function (array $row) use (
            &$done,
        ): ?array {
            if ($row['rejected_at'] !== null) {
                return null;
            }
            if ($row['used_at'] !== null || $row['claimed_at'] === null) {
                throw ApiException::linkCodeInvalid();
            }
            $done = true;

            return ['rejectedAt' => new DateTimeImmutable()];
        });

        if ($done) {
            $this->audit($user, 'gamelink.link_rejected', $code);
            if (!$code->conflict) {
                $this->tellGame($code, 'gamelink.game.rejected', $user->locale);
            }
        }
    }

    /**
     * Lock the code row, let $step decide, write its changes, commit.
     * The decision reads the locked row; changes go through the entity, so the ORM heap never holds a stale copy.
     *
     * @param array<string, mixed> $where
     * @param callable(array<string, mixed>): ?array<string, mixed> $step entity property changes, or null for none
     */
    private function transition(array $where, callable $step): LinkCode
    {
        $database = db();
        $database->begin();

        try {
            $select = $database->select()->from('link_codes')->forUpdate();
            foreach ($where as $column => $value) {
                $select->where($column, $value);
            }
            $row = $select->run()->fetch();
            if (!is_array($row)) {
                throw ApiException::linkCodeInvalid();
            }

            $changes = $step($row);
            $code = LinkCode::findByPK((int) $row['id']) ?? throw ApiException::linkCodeInvalid();
            if ($changes !== null) {
                foreach ($changes as $property => $value) {
                    $code->{$property} = $value;
                }
                $code->saveOrFail();
            }
            $database->commit();

            return $code;
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }
    }

    /** @param array<string, mixed> $row */
    private static function expired(array $row): bool
    {
        return new DateTimeImmutable((string) $row['expires_at'], new DateTimeZone('UTC')) <= new DateTimeImmutable();
    }

    /** @param array<string, mixed> $row */
    private static function identity(array $row): IdentityRef
    {
        return new IdentityRef((string) $row['identity_type'], (string) $row['identity_value']);
    }

    private function audit(User $user, string $action, LinkCode $code): void
    {
        try {
            $log = new AuditLog();
            $log->actor = $user;
            $log->action = $action;
            $log->entity = 'link_code';
            $log->entityId = (string) $code->id;
            $log->payload = [
                'identity' => $code->identity_type . ':' . $code->identity_value,
                'name' => $code->identity_name,
                'server_id' => $code->server_id,
            ];
            $log->saveOrFail();
        } catch (Throwable $e) {
            logs()->warning('gamelink.audit_failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Chat line to the claiming player, only when their server reported `message.player` and they are online.
     */
    private function tellGame(LinkCode $code, string $key, ?string $locale): void
    {
        $serverId = (int) $code->server_id;
        if ($serverId <= 0 || !in_array('message.player', LinkLiveState::actions($serverId), true)) {
            return;
        }

        try {
            app(CommandDeliveryQueue::class)->enqueueAction(
                $serverId,
                'message.player',
                ['text' => __($key, [], $locale)],
                'gamelink',
                player: new IdentityRef((string) $code->identity_type, (string) $code->identity_value),
                playerName: $code->identity_name,
                requireOnline: true,
                expiresAt: ElapsedTime::shift(new DateTimeImmutable(), LinkAccounts::CODE_TTL),
            );
        } catch (Throwable $e) {
            logs()->warning('gamelink.tell_game_failed', ['server' => $serverId, 'error' => $e->getMessage()]);
        }
    }
}
