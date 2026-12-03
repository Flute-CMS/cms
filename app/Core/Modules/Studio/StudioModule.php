<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio;

final class StudioModule
{
    public const VIEWS_NAMESPACE = 'studio';

    public static function path(string $relative = ''): string
    {
        return $relative === '' ? __DIR__ : __DIR__ . '/' . ltrim($relative, '/');
    }
}
