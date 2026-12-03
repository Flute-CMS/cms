<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

final class ModuleDeployAuditor
{
    /**
     * @param array<string,mixed> $extra
     */
    public function record(string $action, string $moduleKey, array $extra = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'module', $moduleKey, ['module' => $moduleKey] + $extra);
    }
}
