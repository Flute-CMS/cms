<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

/**
 * The pre-publish checks: core ones plus whatever modules add. A check that
 * throws is skipped (and logged) — the dialog never breaks because of one.
 * Issues come back errors first, then warnings, then notices.
 */
final class PublishChecks
{
    /** @var array<string, PublishCheck> */
    private array $checks = [];

    public function add(PublishCheck $check): void
    {
        $this->checks[$check->key()] = $check;
    }

    public function get(string $key): ?PublishCheck
    {
        return $this->checks[$key] ?? null;
    }

    /**
     * @param callable(string, array): string $t translator of the issue keys
     * @param list<string> $only check keys to run; empty = every check
     * @return list<array{check: string, severity: string, message: string, page: int, block: string, fix: ?array, fixLabel: string}>
     */
    public function run(CheckContext $context, callable $t, array $only = []): array
    {
        $issues = [];
        $checks = $only === [] ? $this->checks : array_intersect_key($this->checks, array_flip($only));

        foreach ($checks as $key => $check) {
            try {
                foreach ($check->run($context) as $issue) {
                    $row = $issue->toArray($t);
                    $row['check'] = $key;
                    $issues[] = $row;
                }
            } catch (\Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning("Studio publish check '{$key}' failed: " . $e->getMessage());
                }
            }
        }

        usort(
            $issues,
            static fn(array $a, array $b): int => (
                CheckIssue::ORDER[$a['severity']] <=> CheckIssue::ORDER[$b['severity']]
            ),
        );

        return $issues;
    }
}
