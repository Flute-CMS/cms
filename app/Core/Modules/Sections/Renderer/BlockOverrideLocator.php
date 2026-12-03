<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

final class BlockOverrideLocator
{
    public static function locate(): ?BlockOverrides
    {
        try {
            if (!function_exists('app') || !app()->has(BlockOverrides::class)) {
                return null;
            }

            $overrides = app(BlockOverrides::class);

            return $overrides instanceof BlockOverrides ? $overrides : null;
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs('sections')->warning('sections.overrides_unavailable', ['error' => $e->getMessage()]);
            }

            return null;
        }
    }
}
