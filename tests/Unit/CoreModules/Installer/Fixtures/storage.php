<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

function storage_path(string $path = ''): string
{
    return $GLOBALS['installer_config_base'] . '/storage/' . $path;
}
