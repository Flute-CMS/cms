<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Queries;

use Flute\Admin\Packages\Redirects\Support\ConditionCatalog;
use Flute\Admin\Packages\Redirects\Support\RedirectDiagnostics;
use Flute\Admin\Packages\Redirects\Support\RedirectTargetCheck;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Redirect;

/**
 * The full rule set is read once per request and then filtered, sorted and paged in PHP: counters and diagnostics need all of it.
 */
final class RedirectListQuery
{
    private const SORT = ['id', 'fromUrl', 'toUrl'];

    /** @var list<array<string, mixed>>|null */
    private ?array $all = null;

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $rows = $this->filter($state);

        $field = in_array((string) $state->sort(), self::SORT, true) ? (string) $state->sort() : 'id';
        $dir = strtolower($state->direction()) === 'asc' ? 1 : -1;

        usort($rows, static function (array $a, array $b) use ($field, $dir): int {
            $left = $a[$field];
            $right = $b[$field];

            $cmp = is_int($left) ? $left <=> $right : strnatcasecmp((string) $left, (string) $right);

            return $cmp * $dir;
        });

        return [
            'rows' => array_slice($rows, $state->offset(), $state->perPage()),
            'total' => count($rows),
        ];
    }

    /**
     * @return array{all: int, conditional: int, always: int, issues: int}
     */
    public function counts(): array
    {
        $rows = $this->rows();

        $conditional = 0;
        $issues = 0;
        foreach ($rows as $row) {
            if ($row['conditionCount'] > 0) {
                $conditional++;
            }
            if ($row['issues'] !== []) {
                $issues++;
            }
        }

        return [
            'all' => count($rows),
            'conditional' => $conditional,
            'always' => count($rows) - $conditional,
            'issues' => $issues,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filter(TableState $state): array
    {
        $rows = $this->rows();

        $search = trim($state->search());
        if ($search !== '') {
            $rows = array_filter(
                $rows,
                static fn(array $row): bool => (
                    mb_stripos($row['fromUrl'], $search) !== false
                    || mb_stripos($row['toUrl'], $search) !== false
                ),
            );
        }

        $rows = match ((string) ( $state->filters()['state'] ?? '' )) {
            'conditional' => array_filter($rows, static fn(array $row): bool => $row['conditionCount'] > 0),
            'always' => array_filter($rows, static fn(array $row): bool => $row['conditionCount'] === 0),
            'issues' => array_filter($rows, static fn(array $row): bool => $row['issues'] !== []),
            default => $rows,
        };

        return array_values($rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        /** @var list<Redirect> $redirects */
        $redirects = rep(Redirect::class)
            ->select()
            ->load('conditionGroups')
            ->load('conditionGroups.conditions')
            ->fetchAll();

        $rows = array_map(fn(Redirect $r): array => $this->toRow($r), $redirects);

        $diagnostics = new RedirectDiagnostics(array_map(static fn(array $row): array => [
            'id' => $row['id'],
            'from' => $row['fromUrl'],
            'to' => $row['toUrl'],
            'conditional' => $row['conditionCount'] > 0,
        ], $rows));

        $targets = new RedirectTargetCheck();

        foreach ($rows as $index => $row) {
            $issues = $diagnostics->issuesFor($row['id']);
            $target = $targets->issueFor($row['toUrl']);

            $rows[$index]['issues'] = $target === null ? $issues : [...$issues, $target];
        }

        $this->all = $rows;

        return $this->all;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(Redirect $redirect): array
    {
        $summary = [];
        $count = 0;

        foreach ($redirect->conditionGroups as $group) {
            foreach ($group->conditions ?? [] as $condition) {
                $count++;
                $summary[] = ConditionCatalog::describe($condition->type, $condition->operator, $condition->value);
            }
        }

        return [
            'id' => $redirect->id,
            'fromUrl' => $redirect->fromUrl,
            'toUrl' => $redirect->toUrl,
            'statusCode' => $redirect->statusCode,
            'conditions' => $summary,
            'conditionCount' => $count,
            'groupCount' => count($redirect->conditionGroups),
            'issues' => [],
        ];
    }
}
