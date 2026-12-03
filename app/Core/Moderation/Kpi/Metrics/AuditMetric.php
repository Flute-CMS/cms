<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Metrics;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\SiteWideMetric;

/**
 * Actions of staff accounts counted from the site's journal: what the core already writes there (decisions
 * in queues, restrictions, comment moderation) is never counted a second time anywhere. One query for a roster.
 */
final class AuditMetric implements SiteWideMetric
{
    /**
     * @param list<string> $actions exact actions, or prefixes ending with a dot
     * @param ?string $entity only records of this object kind; '!kind' = any but this one
     * @param ?string $entityPrefix only records whose object id starts so (`<queue>:`)
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly array $actions,
        private readonly ?string $entity = null,
        private readonly ?string $entityPrefix = null,
        private readonly array $labelParams = [],
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return (string) __($this->label, $this->labelParams);
    }

    public function unit(): string
    {
        return self::COUNT;
    }

    public function values(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to, ?array $serverIds): ?array
    {
        if ($userIds === []) {
            return [];
        }
        $query = db()
            ->select(['actor_id', new Fragment('COUNT(*) AS n')])
            ->from('audit_logs')
            ->where('actor_id', 'IN', new Parameter($userIds))
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->groupBy('actor_id');
        $exact = array_values(array_filter($this->actions, static fn(string $a): bool => !str_ends_with($a, '.')));
        $prefixes = array_values(array_filter($this->actions, static fn(string $a): bool => str_ends_with($a, '.')));
        $query->where(static function (SelectQuery $q) use ($exact, $prefixes): void {
            if ($exact !== []) {
                $q->orWhere('action', 'IN', new Parameter($exact));
            }
            foreach ($prefixes as $prefix) {
                $q->orWhere('action', 'LIKE', addcslashes($prefix, '%_\\') . '%');
            }
        });
        if ($this->entity !== null) {
            str_starts_with($this->entity, '!')
                ? $query->where('entity', '!=', substr($this->entity, 1))
                : $query->where('entity', $this->entity);
        }
        if ($this->entityPrefix !== null) {
            $query->where('entity_id', 'LIKE', addcslashes($this->entityPrefix, '%_\\') . '%');
        }
        $out = [];
        foreach ($query->fetchAll() as $row) {
            $out[(int) $row['actor_id']] = (int) $row['n'];
        }

        return $out;
    }
}
