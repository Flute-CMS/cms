<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

/**
 * Compact view of one stored Profile for the dev indicator. Plain arrays only: sent to the browser as JSON.
 *
 * @phpstan-type Issue array{level:string,kind:string,type:string,title:string,detail:string,where:string,
 *     key:string,args:array<string,string|int|float>,frame:array<string,mixed>|null,stack:list<array<string,mixed>>}
 * @phpstan-type Query array{sql:string,count:int,ms:float,max:float,caller:string,nPlusOne:bool,slow:bool}
 */
final class ProfileSummary
{
    public const SLOW_QUERY_MS = 20.0;

    public const SLOW_REQUEST_MS = 500.0;

    /** Same query shape this many times in one request reads as an N+1 loop. */
    public const N_PLUS_ONE = 5;

    /**
     * @return array{token:string,method:string,url:string,status:int,statusText:string,route:string,
     *     controller:string,ms:float,memory:int,memoryLimit:int,db:array{count:int,ms:float},
     *     cache:array{hits:int,reads:int,rate:float|null},phases:list<array{label:string,ms:float}>,
     *     queries:list<Query>,issues:list<Issue>,level:string,label:string,routeName:string}
     *
     * @param bool $withSource add code frames and call stacks (read from app/ files) to issues
     */
    public static function of(Profile $profile, bool $withSource = false): array
    {
        $request = $profile->getCollectorData('request');
        $time = $profile->getCollectorData('time');
        $memory = $profile->getCollectorData('memory');
        $db = $profile->getCollectorData('db');
        $cache = $profile->getCollectorData('cache');
        $status = $profile->getStatusCode();
        $statusText = self::str($request['status_text'] ?? '');
        $ms = self::num($time['total'] ?? 0);
        $queries = self::queries(self::list($db['queries'] ?? null));
        $issues = self::issues($profile, $queries, $statusText, $withSource);
        $routeName = self::str($request['route'] ?? '');

        $phases = [];
        foreach (self::list($time['phases'] ?? null) as $label => $phaseMs) {
            $phases[] = ['label' => (string) $label, 'ms' => round(self::num($phaseMs), 2)];
        }

        return [
            'token' => $profile->getToken(),
            'method' => $profile->getMethod(),
            'url' => $profile->getUrl(),
            'status' => $status,
            'statusText' => $statusText,
            'route' => self::str($request['route'] ?? ''),
            'controller' => self::str($request['controller'] ?? ''),
            'ms' => round($ms, 1),
            'memory' => (int) self::num($memory['peak'] ?? 0),
            'memoryLimit' => (int) self::num($memory['limit'] ?? -1),
            'db' => ['count' => (int) self::num($db['count'] ?? 0), 'ms' => round(self::num($db['time_ms'] ?? 0), 1)],
            'cache' => [
                'hits' => (int) self::num($cache['hits'] ?? 0),
                'reads' => (int) self::num($cache['reads'] ?? 0),
                'rate' => is_numeric($cache['hit_rate'] ?? null) ? (float) $cache['hit_rate'] : null,
            ],
            'phases' => $phases,
            'queries' => $queries,
            'issues' => $issues,
            'level' => self::level($status, $ms, $issues),
            'label' => self::label($profile),
            // Generated names ("route_57e30a…") say nothing; only named routes are shown.
            'routeName' => preg_match('/^route_[0-9a-f]{16,}$/', $routeName) === 1 ? '' : $routeName,
        ];
    }

    private static function label(Profile $profile): string
    {
        $controller = self::str($profile->getCollectorData('request')['controller'] ?? '');
        if (str_contains($controller, '::') && !str_contains($controller, 'Closure')) {
            [$class, $method] = explode('::', $controller, 2);
            $short = substr((string) strrchr('\\' . $class, '\\'), 1);

            return $short . '@' . $method;
        }

        $matched = self::list($profile->getCollectorData('routing')['matched'] ?? null);
        $pattern = self::str($matched['path'] ?? '');

        return $pattern !== '' ? $pattern : (string) parse_url($profile->getUrl(), PHP_URL_PATH);
    }

    /**
     * ok | warn | error — the dot on the indicator.
     *
     * @param list<Issue> $issues
     */
    public static function level(int $status, float $ms, array $issues): string
    {
        $levels = array_column($issues, 'level');
        if ($status >= 500 || in_array('error', $levels, true)) {
            return 'error';
        }

        return $levels !== [] || $status >= 400 || $ms >= self::SLOW_REQUEST_MS ? 'warn' : 'ok';
    }

    /**
     * @param array<array-key,mixed> $rows
     * @return list<Query>
     */
    private static function queries(array $rows): array
    {
        /** @var array<string,Query> $groups */
        $groups = [];
        foreach ($rows as $row) {
            $row = self::list($row);
            $sql = self::str($row['sql'] ?? '');
            $shape = self::str($row['shape'] ?? '') ?: $sql;
            $ms = self::num($row['time_ms'] ?? 0);
            $g = $groups[$shape] ?? [
                'sql' => $sql,
                'count' => 0,
                'ms' => 0.0,
                'max' => 0.0,
                'caller' => '',
                'nPlusOne' => false,
                'slow' => false,
            ];
            $g['count']++;
            $g['ms'] += $ms;
            if ($ms >= $g['max']) {
                $g['max'] = $ms;
                $g['caller'] = explode('|', self::str($row['caller'] ?? ''), 2)[0];
            }
            $groups[$shape] = $g;
        }

        $out = [];
        foreach ($groups as $g) {
            $g['ms'] = round($g['ms'], 2);
            $g['max'] = round($g['max'], 2);
            $g['nPlusOne'] = $g['count'] >= self::N_PLUS_ONE;
            $g['slow'] = $g['max'] >= self::SLOW_QUERY_MS;
            $out[] = $g;
        }
        usort($out, static fn(array $a, array $b): int => $b['ms'] <=> $a['ms']);

        return $out;
    }

    /**
     * @param list<Query> $queries
     * @return list<Issue>
     */
    private static function issues(Profile $profile, array $queries, string $statusText, bool $withSource): array
    {
        $issues = [];
        foreach (self::list($profile->getCollectorData('exception')['exceptions'] ?? null) as $e) {
            $e = self::list($e);
            $type = self::str($e['type'] ?? '') ?: 'error';
            $soft = preg_match('/warning|notice|deprecat|strict/i', $type) === 1 && empty($e['fatal']);
            $line = (int) self::num($e['line'] ?? 0);
            $where = self::str($e['file'] ?? '') . ( $line > 0 ? ':' . $line : '' );
            $issue = self::issue($soft ? 'warn' : 'error', 'php', self::str($e['message'] ?? ''), '', $where);
            $issue['type'] = $type;
            if ($withSource) {
                $issue['frame'] = SourceFrame::around($where);
                $issue['stack'] = SourceFrame::stack(self::list($e['trace'] ?? null));
            }
            $issues[] = $issue;
        }

        foreach (self::list($profile->getCollectorData('logs')['records'] ?? null) as $r) {
            $r = self::list($r);
            $bucket = self::str($r['bucket'] ?? '');
            if ($bucket === 'error' || $bucket === 'warning') {
                $where = trim(self::str($r['channel'] ?? '') . ' log · ' . self::str($r['time'] ?? ''), ' ·');
                $level = $bucket === 'error' ? 'error' : 'warn';
                $issues[] = self::issue($level, 'log', self::str($r['message'] ?? ''), '', $where);
            }
        }

        foreach ($queries as $q) {
            if (!$q['nPlusOne'] && !$q['slow']) {
                continue;
            }
            $issue = $q['nPlusOne']
                ? self::issue(
                    'warn',
                    'query',
                    sprintf('Same query ran %d times (N+1)', $q['count']),
                    $q['sql'],
                    $q['caller'],
                )
                : self::issue('warn', 'query', sprintf('Slow query, %.1f ms', $q['max']), $q['sql'], $q['caller']);
            $issue['key'] = $q['nPlusOne'] ? 'issue_n_plus_one' : 'issue_slow_query';
            $issue['args'] = ['count' => $q['count'], 'ms' => round($q['max'], 1)];
            if ($withSource) {
                $issue['frame'] = SourceFrame::around($q['caller']);
            }
            $issues[] = $issue;
        }

        $status = $profile->getStatusCode();
        if ($status >= 400) {
            $title = trim('Responded ' . $status . ' ' . $statusText);
            $issue = self::issue($status >= 500 ? 'error' : 'warn', 'status', $title, '', '');
            $issue['key'] = 'issue_status';
            $issue['args'] = ['status' => $status, 'text' => $statusText];
            $issues[] = $issue;
        }

        return $issues;
    }

    /** @return Issue */
    private static function issue(string $level, string $kind, string $title, string $detail, string $where): array
    {
        return [
            'level' => $level,
            'kind' => $kind,
            'type' => '',
            'title' => $title,
            'detail' => $detail,
            'where' => $where,
            'key' => '',
            'args' => [],
            'frame' => null,
            'stack' => [],
        ];
    }

    /** @return array<array-key,mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
