<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\ReasonPreset;
use Throwable;

/**
 * Reasons modules offer in restriction forms; without a provider the form asks for text.
 */
final class ReasonPresets
{
    private const MAX = 50;

    /** @var list<callable(string): iterable<mixed>> */
    private array $providers = [];

    /** @param callable(string $scope): iterable<ReasonPreset> $provider presets of that scope and the general ones */
    public function register(callable $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * Presets for a form of this scope, in registration order. A provider that throws is
     * logged and skipped; a clause link that is not http(s) or site-relative is dropped.
     *
     * @return list<ReasonPreset>
     */
    public function for(string $scope): array
    {
        $presets = [];
        foreach ($this->providers as $provider) {
            try {
                foreach ($provider($scope) as $preset) {
                    if (
                        $preset instanceof ReasonPreset
                        && trim($preset->label) !== ''
                        && trim($preset->reason) !== ''
                    ) {
                        $presets[] = new ReasonPreset(
                            $preset->label,
                            $preset->reason,
                            $preset->seconds !== null && $preset->seconds > 0 ? $preset->seconds : null,
                            $preset->url === null ? null : Evidence::safeUrl($preset->url),
                        );
                    }
                }
            } catch (Throwable $e) {
                self::warn($scope, $e);
            }
        }

        return array_slice($presets, 0, self::MAX);
    }

    private static function warn(string $scope, Throwable $e): void
    {
        if (function_exists('logs')) {
            try {
                logs()->warning('Reason preset provider failed: ' . $e->getMessage(), ['scope' => $scope]);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — logging must not turn a skipped provider into a broken form
            }
        }
    }
}
