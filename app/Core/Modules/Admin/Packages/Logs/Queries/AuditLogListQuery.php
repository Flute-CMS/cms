<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Queries;

use DateTimeImmutable;
use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Logs\Support\PublishedFrames;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\AuditLog;

/**
 * Read model for the audit_logs table. Rows use the Journal's keys; the raw action code and IP stay for forensics.
 */
final class AuditLogListQuery
{
    /** @var array<string, string> */
    private const SORT = [
        'createdAt' => 'createdAt',
        'action' => 'action',
        'entity' => 'entity',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $logs = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $rows = [];
        foreach ($logs as $log) {
            if ($log instanceof AuditLog) {
                $rows[] = $this->toRow($log);
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array{total: int, today: int}
     */
    public function summary(): array
    {
        return [
            'total' => (int) AuditLog::query()->count(),
            'today' => (int) AuditLog::query()->where('createdAt', '>=', new DateTimeImmutable('today'))->count(),
        ];
    }

    /** @return \Cycle\ORM\Select<AuditLog> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = AuditLog::query()->load('actor');

        $filters = $state->filters();

        $entity = trim((string) ( $filters['entity'] ?? '' ));
        if ($entity !== '') {
            $select->where('entity', $entity);
        }

        $actor = (string) ( $filters['actor'] ?? '' );
        if (ctype_digit($actor)) {
            $select->where('actor_id', (int) $actor);
        }

        $from = JournalListQuery::periodStart((string) ( $filters['period'] ?? '' ));
        if ($from !== null) {
            $select->where('createdAt', '>=', $from);
        }

        $search = trim($state->search());
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb
                    ->where('action', 'like', $like)
                    ->orWhere('entity', 'like', $like)
                    ->orWhere('entityId', 'like', $like)
                    ->orWhere('ip', 'like', $like);
            });
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(AuditLog $log): array
    {
        $actor = $log->actor;

        $target = $log->entity;
        if ($log->entityId !== null && $log->entityId !== '') {
            $target .= ' #' . $log->entityId;
        }

        $event = JournalPresenter::event($log->action);
        $object = JournalPresenter::object($target);
        $when = JournalPresenter::when($log->createdAt);

        return [
            'id' => 'audit:' . $log->id,
            'action' => $log->action,
            'eventLabel' => $event['label'],
            'eventDetail' => $event['detail'] !== ''
                ? $event['detail']
                : PublishedFrames::detail($log->action, $log->getPayload() ?? []),
            'eventIcon' => $event['icon'],
            'tone' => $event['tone'],
            'entity' => $log->entity,
            'entityId' => $log->entityId,
            'objectLabel' => $object['label'],
            'objectId' => $object['id'],
            'ip' => $log->ip,
            'createdAt' => $log->createdAt->format('Y-m-d H:i:s'),
            'occurredTime' => $when['time'],
            'occurredDay' => $when['day'],
            'occurredFull' => $when['full'],
            'actorId' => $actor?->id,
            'actorName' => $actor->name ?? __('admin-audit.labels.system'),
            'actorLogin' => $actor?->login,
            'actorAvatar' => $actor?->getAvatarUrl(),
        ];
    }
}
