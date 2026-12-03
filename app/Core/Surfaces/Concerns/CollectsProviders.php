<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Concerns;

use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

trait CollectsProviders
{
    /**
     * A provider that throws is skipped and logged, so one broken module cannot blank the card.
     * @template P of object
     * @template R
     * @param class-string<P> $contract
     * @param callable(string): bool $can
     * @param callable(P): ?R $map
     * @return list<R>
     */
    private function collect(
        SurfaceRegistry $registry,
        string $key,
        string $contract,
        callable $can,
        callable $map,
    ): array {
        $out = [];
        foreach ($registry->providersAs($key, $contract, $can) as $provider) {
            try {
                $item = $map($provider);
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning(sprintf('Surface %s provider failed: %s', $key, $e->getMessage()), [
                        'provider' => $provider::class,
                    ]);
                }

                continue;
            }
            if ($item !== null) {
                $out[] = $item;
            }
        }

        return $out;
    }
}
