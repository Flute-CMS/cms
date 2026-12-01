<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Flute\Core\Cache\SWRQueue;

/** Every #[Route] definition list of the install in one cache entry, each kept while the disk it was read from holds. */
final class RouteDefinitionBundle
{
    private const KEY = 'route_loader_bundle_v2';

    /** How long a definition list that matched the disk is taken without looking at the disk again. */
    private const TRUST_SECONDS = 30;

    private const MAX_UNVERIFIED_SECONDS = 600;

    /** @var array<string, array{stamp: mixed, defs: array, checked?: int}>|null */
    private ?array $entries = null;

    /** @var array<string, \Closure(): bool> lists served past their trust, compared with the disk after the response */
    private array $unverified = [];

    /** The list compared with the disk moments ago, taken as is; the comparison is a stat of every controller file. */
    public function trusted(string $base): ?array
    {
        $this->entries ??= (array) cache()->get(self::KEY, []);
        $entry = $this->entries[$base] ?? null;

        return is_array($entry)
        && is_array($entry['defs'] ?? null)
        && ( $entry['stamp'] ?? null ) !== null
        && ( $entry['checked'] ?? 0 ) > ( time() - self::TRUST_SECONDS )
            ? $entry['defs']
            : null;
    }

    /**
     * @param callable(mixed): bool $fresh
     * @param callable(): array{0: mixed, 1: array, 2: int} $build stamp, definitions, latest mtime of the files
     */
    public function take(string $base, callable $fresh, callable $build): array
    {
        $trusted = $this->trusted($base);
        if ($trusted !== null) {
            return $trusted;
        }

        $entry = $this->entries[$base] ?? null;
        if (is_array($entry) && is_array($entry['defs'] ?? null) && ( $entry['stamp'] ?? null ) !== null) {
            // Middleware is part of a definition: past this age a list is never served before it is compared.
            if (PHP_SAPI !== 'cli' && ( $entry['checked'] ?? 0 ) > ( time() - self::MAX_UNVERIFIED_SECONDS )) {
                $this->unverified[$base] = static fn(): bool => $fresh($entry['stamp']);
                $this->save();

                return $entry['defs'];
            }

            if ($fresh($entry['stamp'])) {
                $this->entries[$base]['checked'] = time();
                $this->save();

                return $entry['defs'];
            }
        }

        [$stamp, $definitions, $newest] = $build();

        // A file saved seconds ago may still run from the opcode cache as it was: what reflection said about
        // it is not kept under the new stat, the next request asks again.
        $index = DefinedRoutes::index($definitions);
        $this->entries[$base] = [
            'stamp' => $newest > ( time() - 10 ) ? null : $stamp,
            'defs' => $index,
            'checked' => time(),
        ];
        $this->save();

        return $index;
    }

    /** After the response, once (the queue keeps one task per id), with everything this request added. */
    private function save(): void
    {
        SWRQueue::queue('router.bundle', function (): void {
            foreach ($this->unverified as $base => $fresh) {
                if ($fresh()) {
                    $this->entries[$base]['checked'] = time();
                } else {
                    unset($this->entries[$base]);
                }
            }
            $this->unverified = [];
            cache()->set(self::KEY, $this->entries, 86400);
        });
    }
}
