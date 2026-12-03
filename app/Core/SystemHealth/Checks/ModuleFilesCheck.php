<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class ModuleFilesCheck implements HealthProbe
{
    public function __construct(
        private readonly ModuleRemoteFiles $files,
    ) {
    }

    public function key(): string
    {
        return 'modules.files';
    }

    public function check(): HealthResult
    {
        $missing = count($this->files->missing());

        return (
            $missing === 0
                ? HealthResult::ok('', ['reason' => 'ok'])
                : HealthResult::warn("{$missing} module file(s) not fetched yet", [
                    'reason' => 'missing',
                    'count' => $missing,
                    'url' => '/admin/diagnostics/module-files',
                ])
        );
    }
}
