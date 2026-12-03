<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

/**
 * Text reports built server-side: a short markdown summary and a dump an agent can dig into.
 */
final class FluteExceptionReport
{
    private const AI_FRAME_LIMIT = 10;
    private const AI_CODE_RADIUS = 4;
    private const AI_QUERY_LIMIT = 5;
    private const AI_BODY_LIMIT = 1200;

    /**
     * @param array<string, mixed> $ctx
     */
    public function __construct(
        private readonly array $ctx,
    ) {
    }

    public function markdown(): string
    {
        $ctx = $this->ctx;
        $req = is_array($ctx['request'] ?? null) ? $ctx['request'] : [];
        $env = is_array($ctx['environment'] ?? null) ? $ctx['environment'] : [];

        $out =
            '## '
            . (string) ( $ctx['class'] ?? '' )
            . "\n\n"
            . (string) ( $ctx['message'] ?? '' )
            . "\n\n"
            . '`'
            . $this->loc((string) ( $ctx['file'] ?? '' ), (int) ( $ctx['line'] ?? 0 ))
            . "`\n\n"
            . '- Status: '
            . (int) ( $ctx['status_code'] ?? 500 )
            . "\n";

        if (( $req['url'] ?? '' ) !== '') {
            $out .= '- Request: ' . strtoupper((string) ( $req['method'] ?? '' )) . ' ' . $req['url'] . "\n";
        }

        $out .= '- PHP ' . (string) ( $env['php'] ?? PHP_VERSION );
        if (( $env['flute_version'] ?? '' ) !== '') {
            $out .= ' / Flute ' . $env['flute_version'];
        }
        $out .= "\n";

        if (( $ctx['occurred_at'] ?? '' ) !== '') {
            $out .= '- Occurred at: ' . $ctx['occurred_at'] . "\n";
        }

        return $out . "\n### Stack trace\n\n```\n" . (string) ( $ctx['trace_string'] ?? '' ) . "\n```\n";
    }

    /**
     * Everything an assistant needs to start digging without asking follow-ups.
     */
    public function forAi(): string
    {
        $ctx = $this->ctx;
        $chain = is_array($ctx['chain'] ?? null) ? $ctx['chain'] : [];
        $root = $chain !== [] ? $chain[array_key_last($chain)] : [];

        $out =
            '# '
            . (int) ( $ctx['status_code'] ?? 500 )
            . ' '
            . (string) ( $ctx['class'] ?? '' )
            . "\n\n"
            . (string) ( $ctx['message'] ?? '' )
            . "\n\n"
            . '- Thrown at: `'
            . $this->loc((string) ( $ctx['file'] ?? '' ), (int) ( $ctx['line'] ?? 0 ))
            . "`\n";

        if ($root !== [] && count($chain) > 1) {
            $out .=
                '- Root cause: `'
                . (string) ( $root['class'] ?? '' )
                . '` — '
                . (string) ( $root['message'] ?? '' )
                . ' at `'
                . $this->loc((string) ( $root['file'] ?? '' ), (int) ( $root['line'] ?? 0 ))
                . "`\n";
        }

        $lead = $chain[0] ?? [];
        if (( $lead['views'] ?? [] ) !== []) {
            $out .= '- While rendering: `' . implode('` → `', array_map('strval', $lead['views'])) . "`\n";
        }

        if (( $lead['query'] ?? null ) !== null) {
            $out .= "- Failed query:\n\n```sql\n" . (string) $lead['query'] . "\n```\n";
        }

        $suspects = $this->suspects($chain);
        if ($suspects !== []) {
            $out .=
                '- Start digging in: '
                . implode(', ', array_map(static fn(string $file): string => '`' . $file . '`', $suspects))
                . "\n";
        }

        $out .=
            $this->chainSection($chain)
            . $this->requestSection()
            . $this->framesSection($chain)
            . $this->environmentSection()
            . $this->queriesSection();

        return $out . "\n## Raw stack trace\n\n```\n" . (string) ( $ctx['trace_string'] ?? '' ) . "\n```\n";
    }

    /**
     * @return list<string>
     */
    private function suspects(array $chain): array
    {
        $files = [];

        foreach ($chain as $link) {
            foreach ((array) ( $link['trace'] ?? [] ) as $frame) {
                if (!is_array($frame) || !empty($frame['vendor']) || ( $frame['file'] ?? '' ) === '') {
                    continue;
                }
                $files[$this->loc((string) $frame['file'], (int) ( $frame['line'] ?? 0 ))] = true;
                if (count($files) >= 5) {
                    break 2;
                }
            }
        }

        return array_keys($files);
    }

    private function chainSection(array $chain): string
    {
        if (count($chain) < 2) {
            return '';
        }

        $out = "\n## Exception chain\n\n";
        foreach ($chain as $i => $link) {
            $out .=
                ( $i + 1 )
                . '. `'
                . (string) ( $link['class'] ?? '' )
                . '` — '
                . (string) ( $link['message'] ?? '' )
                . ' (`'
                . $this->loc((string) ( $link['file'] ?? '' ), (int) ( $link['line'] ?? 0 ))
                . "`)\n";
        }

        return $out;
    }

    private function requestSection(): string
    {
        $req = is_array($this->ctx['request'] ?? null) ? $this->ctx['request'] : [];
        $route = is_array($this->ctx['route'] ?? null) ? $this->ctx['route'] : [];

        if ($req === [] && $route === []) {
            return '';
        }

        $out = "\n## Request\n\n";
        if (( $req['url'] ?? '' ) !== '') {
            $out .= '- `' . strtoupper((string) ( $req['method'] ?? '' )) . ' ' . $req['url'] . "`\n";
        }
        if (!empty($req['hx_request'])) {
            $out .=
                '- HTMX request'
                . ( ( $req['hx_target'] ?? '' ) !== '' ? ' → target `' . $req['hx_target'] . '`' : '' )
                . "\n";
        }
        if ($route !== []) {
            $out .=
                '- Route: `'
                . (string) ( $route['name'] ?? '—' )
                . '` `'
                . (string) ( $route['uri'] ?? '' )
                . '`'
                . ( ( $route['action'] ?? '' ) !== '' ? ' → `' . $route['action'] . '`' : '' )
                . "\n";
        }

        $payload = $req['json'] ?? ( !empty($req['post']) ? $req['post'] : null );
        if ($payload !== null && $payload !== []) {
            $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                $out .= "\nPayload:\n\n```json\n" . $this->clamp($encoded, self::AI_BODY_LIMIT) . "\n```\n";
            }
        }

        return $out;
    }

    /**
     * App frames with the surrounding source and captured arguments.
     *
     */
    private function framesSection(array $chain): string
    {
        $out = '';
        $printed = 0;

        foreach ($chain as $link) {
            $frames = array_values(array_filter(
                (array) ( $link['trace'] ?? [] ),
                static fn($frame): bool => is_array($frame) && empty($frame['vendor']),
            ));

            if ($frames === []) {
                continue;
            }

            $out .= "\n## " . (string) ( $link['short'] ?? $link['class'] ?? '' ) . " — app frames\n";

            foreach ($frames as $frame) {
                if ($printed >= self::AI_FRAME_LIMIT) {
                    $out .= "\n_(frame list truncated)_\n";

                    return $out;
                }

                $out .=
                    "\n### #"
                    . (int) ( $frame['index'] ?? 0 )
                    . ' '
                    . (string) ( $frame['call'] ?? '' )
                    . ' — `'
                    . $this->loc((string) ( $frame['file'] ?? '' ), (int) ( $frame['line'] ?? 0 ))
                    . "`\n";

                $code = $this->codeBlock(is_array($frame['code'] ?? null) ? $frame['code'] : []);
                if ($code !== '') {
                    $out .= "\n```php\n" . $code . "```\n";
                }

                $args = is_array($frame['args'] ?? null) ? $frame['args'] : [];
                if ($args !== []) {
                    $out .= "\nArguments:\n";
                    foreach (array_values($args) as $i => $arg) {
                        $out .= '- `#' . $i . '` ' . (string) $arg . "\n";
                    }
                }

                $printed++;
            }
        }

        return $out;
    }

    private function codeBlock(array $code): string
    {
        $highlight = null;
        foreach ($code as $row) {
            if (is_array($row) && !empty($row['highlight'])) {
                $highlight = (int) $row['no'];
                break;
            }
        }

        $out = '';
        foreach ($code as $row) {
            if (!is_array($row)) {
                continue;
            }
            $no = (int) ( $row['no'] ?? 0 );
            if ($highlight !== null && abs($no - $highlight) > self::AI_CODE_RADIUS) {
                continue;
            }
            $marker = $no === $highlight ? '>' : ' ';
            $out .=
                $marker . str_pad((string) $no, 5, ' ', STR_PAD_LEFT) . ' | ' . (string) ( $row['code'] ?? '' ) . "\n";
        }

        return $out;
    }

    private function environmentSection(): string
    {
        $env = is_array($this->ctx['environment'] ?? null) ? $this->ctx['environment'] : [];
        $metrics = is_array($this->ctx['metrics'] ?? null) ? $this->ctx['metrics'] : [];

        $parts = [];
        $parts[] = 'PHP ' . (string) ( $env['php'] ?? PHP_VERSION );
        if (( $env['flute_version'] ?? '' ) !== '') {
            $parts[] = 'Flute ' . $env['flute_version'];
        }
        if (( $env['app_env'] ?? '' ) !== '') {
            $parts[] = 'env ' . $env['app_env'];
        }
        if (isset($metrics['elapsed_ms'])) {
            $parts[] = $metrics['elapsed_ms'] . ' ms';
        }
        if (isset($metrics['memory_mb'])) {
            $parts[] = $metrics['memory_mb'] . ' MB peak';
        }

        return (
            "\n## Environment\n\n- "
            . implode(' · ', $parts)
            . "\n"
            . ( ( $this->ctx['occurred_at'] ?? '' ) !== '' ? '- Occurred at: ' . $this->ctx['occurred_at'] . "\n" : '' )
        );
    }

    private function queriesSection(): string
    {
        $queries = is_array($this->ctx['queries'] ?? null) ? $this->ctx['queries'] : [];
        if ($queries === []) {
            return '';
        }

        $out = "\n## Last DB queries (" . count($queries) . ")\n\n```sql\n";
        foreach (array_slice($queries, -self::AI_QUERY_LIMIT) as $query) {
            if (!is_array($query)) {
                continue;
            }
            $out .= (string) ( $query['query'] ?? '' ) . ";\n";
        }

        return $out . "```\n";
    }

    private function loc(string $file, int $line): string
    {
        if ($file === '') {
            return 'internal';
        }

        return $line > 0 ? $file . ':' . $line : $file;
    }

    private function clamp(string $value, int $max): string
    {
        return strlen($value) <= $max ? $value : substr($value, 0, $max) . "\n… truncated";
    }
}
