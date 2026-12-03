<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Themes;

use Flute\Core\Modules\Studio\Http\StudioInjector;

/**
 * Where an editor's preview theme shows: Studio's own views of the site and the canvas's htmx re-renders,
 * never Studio's chrome requests to `/wire`, which act on the real active theme.
 */
final class CanvasScope
{
    public static function accepts(): bool
    {
        $path = request()->getPathInfo();

        if (str_starts_with($path, '/wire') || str_starts_with($path, '/live')) {
            return request()->headers->get(StudioInjector::HEADER) === StudioInjector::CANVAS;
        }

        return StudioInjector::requested() !== '';
    }
}
