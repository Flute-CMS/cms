<?php

declare(strict_types = 1);

namespace Flute\Core\Journal\Sources;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\ORM\Select\JoinableLoader;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Journal\Contracts\JournalSourceProvider;
use Flute\Core\Journal\Values\JournalEntry;
use Flute\Core\Journal\Values\JournalPage;
use Flute\Core\Journal\Values\JournalQuery;
use Flute\Core\Surfaces\Attributes\JournalSource;

#[JournalSource]
final class AuditLogJournalSource implements JournalSourceProvider
{
    /** Event kinds of the journal filter: kind => the action verbs it covers. */
    public const EVENT_KINDS = [
        'created' => ['create', 'add', 'store', 'install', 'publish'],
        'updated' => ['update', 'edit', 'save', 'set', 'replace', 'toggle', 'reorder', 'move'],
        'deleted' => ['delete', 'remove', 'destroy', 'uninstall'],
        'signin' => ['login', 'logout'],
    ];

    public const EVENT_ALL = 'all';

    /** Lookups and visitor steps stored as screen actions before they stopped being recorded. */
    private const STORED_LOOKUPS = [
        'lint',
        'look',
        'read',
        'seen',
        'pending',
        'list',
        'keys',
        'select',
        'servers',
        'directions',
        'status',
        'history',
        'login',
        'buy',
        'cart-add',
        'cart-another',
        'cart-change',
        'cart-quantity',
        'cart-remove',
        'pickProvider',
        'setupProvider',
    ];

    public function source(): string
    {
        return 'audit';
    }

    public function label(): string
    {
        return 'admin-journal.sources.audit';
    }

    public function page(JournalQuery $query): JournalPage
    {
        $total = $this->build($query)->count();

        /** @var iterable<AuditLog> $rows */
        $rows = $this
            ->build($query)
            ->orderBy('createdAt', 'DESC')
            ->limit($query->perPage)
            ->offset($query->offset())
            ->fetchAll();

        $entries = [];
        foreach ($rows as $log) {
            if ($log instanceof AuditLog) {
                $entries[] = $this->toEntry($log);
            }
        }

        return new JournalPage($entries, (int) $total);
    }

    /** @return \Cycle\ORM\Select<AuditLog> */
    private function build(JournalQuery $query): \Cycle\ORM\Select
    {
        $select = AuditLog::query()->load('actor');

        // Read-only UI calls recorded before they were filtered at the source
        // ("Status", "Screen state", "Icons"...): no object, no change — noise.
        $select->where(
            'action',
            'NOT IN',
            new Parameter(array_map(
                static fn(string $name): string => 'admin.action.' . $name,
                [...AdminAuditRecorder::READ_ONLY_ACTIONS, ...self::STORED_LOOKUPS],
            )),
        );
        // A visitor's own step, stored as a screen action before only staff were followed.
        $select->where(
            static fn($q) => $q->where('action', 'NOT LIKE', 'admin.action.%')->orWhere('actor_id', '!=', null),
        );

        $actorId = $query->scopedToActorId ?? $query->actorId;
        if ($actorId !== null) {
            $select->where('actor_id', $actorId);
        }

        if ($query->dateFrom !== null) {
            $select->where('createdAt', '>=', $query->dateFrom);
        }
        if ($query->dateTo !== null) {
            $select->where('createdAt', '<=', $query->dateTo);
        }

        $entity = $query->filter('entity');
        if ($entity !== '') {
            $select->where('entity', $entity);
        }
        $entityId = $query->filter('entity_id');
        if ($entityId !== '') {
            $select->where('entityId', $entityId);
        }

        $this->filterEvent($select, $query->filter('event'));

        $search = trim((string) $query->search);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            // A left join: a record nobody signed in for (a scheduled task, a webhook) is searched too.
            $select->with('actor', ['method' => JoinableLoader::LEFT_JOIN]);
            // Actor name/login included: "who touched this" is the question the
            // journal gets asked, and searching by admin was impossible before.
            $select->where(static function ($qb) use ($like): void {
                $qb
                    ->where('action', 'like', $like)
                    ->orWhere('entity', 'like', $like)
                    ->orWhere('entityId', 'like', $like)
                    ->orWhere('ip', 'like', $like)
                    ->orWhere('actor.name', 'like', $like)
                    ->orWhere('actor.login', 'like', $like)
                    // The object's name is only in the payload. The whole payload is not searched: it also keeps request input, nonces among it.
                    ->orWhere(
                        new Fragment(
                            db()->getDriver()->getType() === 'Postgres'
                                ? "CONCAT_WS(' ', payload->>'name', payload->>'title', payload->>'slug')"
                                : "CAST(CONCAT_WS(' ', JSON_UNQUOTE(JSON_EXTRACT(payload, '$.name')), JSON_UNQUOTE(JSON_EXTRACT(payload, '$.title')), JSON_UNQUOTE(JSON_EXTRACT(payload, '$.slug'))) AS CHAR)",
                        ),
                        'like',
                        $like,
                    );
            });
        }

        return $select;
    }

    /**
     * Sign-ins are left out unless asked for: they outnumber every real change.
     * No kind = everything but sign-ins, `all` = no filter, a kind = its verbs.
     */
    private function filterEvent(\Cycle\ORM\Select $select, string $kind): void
    {
        if ($kind === self::EVENT_ALL) {
            return;
        }

        if (!isset(self::EVENT_KINDS[$kind])) {
            foreach (self::EVENT_KINDS['signin'] as $verb) {
                $select->where('action', 'not like', '%.' . $verb);
            }

            return;
        }

        self::whereKind($select, $kind);
    }

    /** Narrows to one event kind's verbs; an unknown kind leaves the select as it is. */
    public static function whereKind(\Cycle\ORM\Select $select, string $kind): void
    {
        $verbs = self::EVENT_KINDS[$kind] ?? null;
        if ($verbs === null) {
            return;
        }

        $select->where(static function ($qb) use ($verbs): void {
            foreach ($verbs as $verb) {
                $qb->orWhere('action', 'like', '%.' . $verb . '%');
            }
        });
    }

    private function toEntry(AuditLog $log): JournalEntry
    {
        $target = $log->entity;
        if ($log->entityId !== null && $log->entityId !== '') {
            $target .= ' #' . $log->entityId;
        }

        return new JournalEntry(
            id: 'audit:' . $log->id,
            source: 'audit',
            action: $log->action,
            occurredAt: $log->createdAt,
            actorName: $log->actor?->name,
            actorId: $log->actor?->id,
            module: $this->moduleOf($log->action, $log->entity),
            target: $target,
            tone: $this->toneOf($log->action),
            ip: $log->ip,
            meta: $log->getPayload() ?? [],
            actorAvatar: $log->actor?->getAvatarUrl(),
            actorLogin: $log->actor?->login,
            url: $this->urlOf($log->entity, $log->entityId),
        );
    }

    /**
     * Admin page of the touched object; the section list when it has no detail screen, null when none exists.
     */
    private function urlOf(string $entity, ?string $entityId): ?string
    {
        $id = (string) $entityId;
        $numeric = $id !== '' && ctype_digit($id);

        $path = match ($entity) {
            'user' => $numeric ? route('admin.players.user', ['user' => $id]) : '/admin/players',
            'role' => '/admin/roles',
            'module' => '/admin/modules',
            'marketplace.module' => '/admin/marketplace',
            'theme' => '/admin/themes',
            'backup' => '/admin/backups',
            'update' => '/admin/update',
            'server' => $numeric ? '/admin/servers/' . $id : '/admin/servers',
            'settings' => '/admin/main-settings',
            'payment.gateway' => '/admin/payment/gateways',
            'api_key' => '/admin/api-keys',
            default => null,
        };

        return $path === null ? null : (string) url($path);
    }

    private function moduleOf(string $action, string $entity): string
    {
        $dot = strpos($action, '.');

        return $dot !== false ? substr($action, 0, $dot) : ( $entity ?: $action );
    }

    private function toneOf(string $action): string
    {
        $a = strtolower($action);
        if (str_contains($a, 'delete') || str_contains($a, 'remove') || str_contains($a, 'ban')) {
            return 'danger';
        }
        if (str_contains($a, 'create') || str_contains($a, 'add') || str_contains($a, 'enable')) {
            return 'success';
        }

        return 'muted';
    }
}
