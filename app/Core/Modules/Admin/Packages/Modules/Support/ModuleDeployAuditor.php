<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Support;

use Flute\Admin\Support\AdminAuditRecorder;

/**
 * Audit collaborator for local module deploy mutations (install/activate/disable/update/uninstall).
 */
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
