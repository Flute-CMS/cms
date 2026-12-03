<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Queries;

use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementRules;

/**
 * Read model for the list. State (scheduled, live, ended) depends on the clock, so the whole set is read once and filtered in PHP.
 */
final class AnnouncementListQuery
{
    private const SORT = ['priority', 'id'];

    /** @var list<array{id: int, name: string, text: string, type: string, style: string, state: string, order: int, priority: int, startsAt: ?\DateTimeImmutable, endsAt: ?\DateTimeImmutable, countdownAt: ?\DateTimeImmutable, _href: string}>|null */
    private ?array $all = null;

    /** @return array{rows: list<array{id: int, name: string, text: string, type: string, style: string, state: string, order: int, priority: int, startsAt: ?\DateTimeImmutable, endsAt: ?\DateTimeImmutable, countdownAt: ?\DateTimeImmutable, _href: string}>, total: int} */
    public function paginate(TableState $state): array
    {
        $rows = $this->rows();
        $filter = (string) ( $state->filters()['state'] ?? '' );
        if (in_array($filter, AnnouncementRules::STATES, true)) {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['state'] === $filter));
        }

        $search = mb_strtolower(trim($state->search()));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => str_contains(
                mb_strtolower($r['name'] . ' ' . $r['text']),
                $search,
            )));
        }

        $field = in_array((string) $state->sort(), self::SORT, true) ? (string) $state->sort() : null;
        $dir = strtolower($state->direction()) === 'asc' ? 1 : -1;
        usort($rows, static fn(array $a, array $b): int => $field !== null
            ? ( $field === 'id' ? $a['id'] <=> $b['id'] : $a['priority'] <=> $b['priority'] ) * $dir
            : [$a['order'], $b['priority'], $b['id']] <=> [$b['order'], $a['priority'], $a['id']]);

        return ['rows' => array_slice($rows, $state->offset(), $state->perPage()), 'total' => count($rows)];
    }

    /** @return array<string, int> state => count, plus `all` */
    public function counts(): array
    {
        $counts = ['all' => 0] + array_fill_keys(AnnouncementRules::STATES, 0);
        foreach ($this->rows() as $row) {
            $counts['all']++;
            $counts[$row['state']]++;
        }

        return $counts;
    }

    /** @return list<array{id: int, name: string, text: string, type: string, style: string, state: string, order: int, priority: int, startsAt: ?\DateTimeImmutable, endsAt: ?\DateTimeImmutable, countdownAt: ?\DateTimeImmutable, _href: string}> */
    private function rows(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $now = time();
        $order = ['live' => 0, 'scheduled' => 1, 'draft' => 2, 'ended' => 3];
        $this->all = [];

        foreach (Announcement::query()->fetchAll() as $a) {
            if (!$a instanceof Announcement) {
                continue;
            }
            $state = AnnouncementRules::stateOf($a, $now);
            $this->all[] = [
                'id' => $a->id,
                'name' => trim(transValue($a->title)) ?: mb_strimwidth(trim(transValue($a->text)), 0, 60, '…'),
                'text' => trim(transValue($a->text)),
                'type' => $a->type,
                'style' => $a->style,
                'state' => $state,
                'order' => $order[$state],
                'priority' => $a->priority,
                'startsAt' => $a->startsAt,
                'endsAt' => $a->endsAt,
                'countdownAt' => $a->countdownAt,
                '_href' => (string) url('/admin/announcements/' . $a->id),
            ];
        }

        return $this->all;
    }
}
