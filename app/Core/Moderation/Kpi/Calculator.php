<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Contracts\SiteWideMetric;
use Flute\Core\Moderation\Contracts\SplitSiteWideMetric;
use Flute\Core\Moderation\Contracts\StaffMetric;
use Throwable;

/**
 * Rows of a period out of the shared metrics: the roster for the interval, one read per metric for all of it,
 * the norm of each member. A metric that fails or that nobody declares is "no data": its conditions are not rated.
 */
final class Calculator
{
    public function __construct(
        private readonly Roster $roster,
        private readonly Norms $norms,
        private readonly StaffMetrics $metrics,
    ) {
    }

    /**
     * @param list<int>|null $only these accounts only
     * @return array<int, array{user: int, player: ?int, group: string, values: array<string, int|null>, norm: ?array, met: ?bool, skip: ?string, reward: ?float, warn: bool, checks: list<array<string, mixed>>}> by account
     */
    public function rows(DateTimeImmutable $from, DateTimeImmutable $to, int $serverId = 0, ?array $only = null): array
    {
        $members = $this->roster->between($from, $to);
        if ($only !== null) {
            $members = array_intersect_key($members, array_flip($only));
        }
        if ($members === []) {
            return [];
        }
        $index = $this->norms->index();
        $perServer = Settings::perServer();
        $rated = fn(array $c): bool => self::counted(
            $this->metrics->get((string) ( $c['metric'] ?? '' )),
            $serverId,
            $perServer,
        );
        $picked = [];
        $keys = Settings::columns();
        foreach ($members as $userId => $member) {
            $norm = $this->norms->pick($member['group'], $serverId, $index, $rated);
            $picked[$userId] = $norm === null ? null : array_replace(Norms::snapshot($norm), [
                    'conditions' => array_values(array_filter($norm->conditions, $rated)),
                ]);
            foreach ($picked[$userId]['conditions'] ?? [] as $c) {
                $keys[] = (string) $c['metric'];
                if (isset($c['per']) && $c['per'] !== '') {
                    $keys[] = (string) $c['per'];
                }
            }
        }
        $values = $this->values(array_values(array_unique($keys)), $members, $from, $to, $serverId, $perServer);

        $newcomer = $to->modify('-' . Settings::int('newcomer_days', 7, 0, 365) . ' days');
        $autoWarn = Settings::on('auto_warn');
        $rows = [];
        foreach ($members as $userId => $member) {
            $norm = $picked[$userId];
            $own = $values[$userId] ?? [];
            $evaluated = Norms::evaluate($norm['conditions'] ?? [], $own);
            $skip = match (true) {
                $member['left'] !== null && $member['left'] < $to => StaffPeriodRow::LEFT,
                $member['joined'] !== null && $member['joined'] > $newcomer => StaffPeriodRow::NEWCOMER,
                $norm === null => StaffPeriodRow::NO_NORM,
                $evaluated['met'] === null => StaffPeriodRow::NO_DATA,
                default => null,
            };
            $met = $skip === null ? $evaluated['met'] : null;
            $rows[$userId] = [
                'user' => $userId,
                'player' => $member['player'],
                'group' => $member['group'],
                'values' => $own,
                'norm' => $norm,
                'met' => $met,
                'skip' => $skip,
                'reward' =>
                    $met === true && $norm['reward'] !== null && (float) $norm['reward'] > 0
                        ? (float) $norm['reward']
                        : null,
                'warn' => $met === false && $norm['warn'] && $autoWarn,
                'checks' => $evaluated['checks'],
            ];
        }

        return $rows;
    }

    /**
     * The running numbers over every server, as the periods will pay them: with a report per server each server's
     * period and the one over every server are rated apart and then told as one row. The numbers shown are the whole.
     *
     * @param list<int>|null $only
     * @return array<int, array<string, mixed>> by account
     */
    public function overall(DateTimeImmutable $from, DateTimeImmutable $to, ?array $only = null): array
    {
        $rows = $this->rows($from, $to, 0, $only);
        if (!Settings::perServer() || $rows === []) {
            return $rows;
        }
        $slices = [];
        foreach (Server::findAll() as $server) {
            $slices[] = [$server->name, $this->rows($from, $to, $server->id, $only)];
        }
        $keys = [];
        foreach ([[null, $rows], ...$slices] as [, $slice]) {
            foreach ($slice as $row) {
                $keys += $row['values'];
            }
        }
        $members = array_intersect_key($this->roster->between($from, $to), $rows);
        $whole = $this->values(array_keys($keys), $members, $from, $to, 0, false);
        foreach ($rows as $userId => $row) {
            $parts = [$row];
            foreach ($slices as [$name, $slice]) {
                if (isset($slice[$userId])) {
                    $parts[] = array_replace($slice[$userId], [
                        'checks' => array_map(
                            static fn(array $c): array => $c + ['server' => $name],
                            $slice[$userId]['checks'],
                        ),
                    ]);
                }
            }
            $rated = array_filter($parts, static fn(array $p): bool => $p['skip'] === null);
            $rewards = array_filter(array_column($parts, 'reward'), static fn($r): bool => $r !== null);
            $rows[$userId] = array_replace($row, [
                'values' => $whole[$userId] ?? [],
                'met' => match (true) {
                    $rated === [] => null,
                    in_array(false, array_column($rated, 'met'), true) => false,
                    default => true,
                },
                'skip' => match (true) {
                    $rated !== [] => null,
                    in_array($row['skip'], [StaffPeriodRow::LEFT, StaffPeriodRow::NEWCOMER], true) => $row['skip'],
                    in_array(StaffPeriodRow::NO_DATA, array_column($parts, 'skip'), true) => StaffPeriodRow::NO_DATA,
                    default => StaffPeriodRow::NO_NORM,
                },
                'reward' => $rewards === [] ? null : (float) array_sum($rewards),
                'warn' => in_array(true, array_column($parts, 'warn'), true),
                'checks' => array_merge(...array_column($parts, 'checks')),
            ]);
        }

        return $rows;
    }

    /**
     * @param list<string> $keys
     * @param array<int, array{user: int, player: ?int}> $members
     * @return array<int, array<string, int|null>>
     */
    private function values(
        array $keys,
        array $members,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $serverId,
        bool $perServer,
    ): array {
        $servers = $serverId > 0 ? [$serverId] : null;
        $userIds = array_keys($members);
        $out = [];
        foreach ($keys as $key) {
            $read = null;
            $metric = $this->metrics->get($key);
            try {
                $read = match (true) {
                    !self::counted($metric, $serverId, $perServer) => null,
                    $metric instanceof SplitSiteWideMetric && $perServer && $serverId === 0 => $metric->siteWideValues(
                        $userIds,
                        $from,
                        $to,
                    ),
                    default => $metric?->values($userIds, $from, $to, $servers),
                };
            } catch (Throwable $e) {
                logs()->warning("Staff numbers: the metric {$key} could not be read: " . $e->getMessage());
            }
            foreach ($userIds as $userId) {
                $out[$userId][$key] = $read === null ? null : (int) ( $read[$userId] ?? 0 );
            }
        }

        return $out;
    }

    /**
     * Whether a metric is counted in this period. With a report per server, server work is paid in its server's period
     * and site work once, in the period over every server; a metric nobody declares stays in as "no data".
     */
    private static function counted(?StaffMetric $metric, int $serverId, bool $perServer): bool
    {
        return match (true) {
            $metric === null, $metric instanceof SplitSiteWideMetric => true,
            $metric instanceof SiteWideMetric => $serverId === 0,
            default => $serverId > 0 || !$perServer,
        };
    }
}
