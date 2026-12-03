<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * What happened to a moderation record: who took and released it, which actions were run
 * and when a note was left. Kept in the site's audit journal under the object
 * `inbox` / `<source>:<item id>`, so the admin journal shows the same rows.
 */
final class InboxHistory
{
    public const TAKEN = 'moderation.claim.take';
    public const RELEASED = 'moderation.claim.release';
    public const TAKEN_OVER = 'moderation.claim.takeover';
    public const ACTION = 'moderation.inbox.action';
    public const NOTE = 'moderation.note.add';

    private const ENTITY = 'inbox';

    private const SHOWN = 50;

    public function __construct(
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Never fails the caller: a record acted upon stays acted upon even when the journal is down.
     *
     * @param ?int $userId null = whoever makes the request
     * @param array<string, scalar> $payload
     */
    public function record(string $source, string $id, string $event, ?int $userId = null, array $payload = []): void
    {
        try {
            $current = user()->getCurrentUser();
            $actor = $userId === null || $current?->id === $userId ? $current : User::findByPK($userId);
            $this->audit->record($event, self::ENTITY, $source . ':' . $id, $payload, $actor);
        } catch (Throwable $e) {
            try {
                logs()->warning('Inbox history was not written: ' . $e->getMessage(), ['source' => $source]);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a journal that is down must not fail the action
            }
        }
    }

    /**
     * Newest first.
     *
     * ponytail: filtered by the journal's `entity` index, then by the record; give
     * `audit_logs` an (entity, entity_id) index when queues keep long histories.
     *
     * @return list<array{event: string, actor: int, label: ?string, at: DateTimeImmutable}>
     */
    public function of(string $source, string $id): array
    {
        $rows = db()
            ->select('action', 'actor_id', 'payload', 'created_at')
            ->from('audit_logs')
            ->where('entity', self::ENTITY)
            ->where('entity_id', $source . ':' . $id)
            ->orderBy('id', 'DESC')
            ->limit(self::SHOWN)
            ->fetchAll();

        $events = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) ( $row['payload'] ?? '' ), true);
            $events[] = [
                'event' => (string) $row['action'],
                'actor' => (int) $row['actor_id'],
                'label' => is_array($payload) && is_string($payload['label'] ?? null) ? $payload['label'] : null,
                'at' => ( new DateTimeImmutable('@' . PresenceLedger::ts($row['created_at'])) )->setTimezone(
                    PresenceLedger::siteZone(),
                ),
            ];
        }

        return $events;
    }
}
