<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Flute\Core\Authorization\AdminAuthorization;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Per-record gate for screens: a policy wins when one exists; otherwise the legacy string permission decides.
 */
trait AuthorizesRecords
{
    /**
     * @throws AccessDeniedHttpException when the action is not permitted
     */
    protected function authorizeRecord(object $record, string $ability, ?string $fallbackPermission = null): void
    {
        $this->adminAuthorization()->authorizeRecord($record, $ability, $fallbackPermission);
    }

    protected function canMutateRecord(object $record, string $ability, ?string $fallbackPermission = null): bool
    {
        return $this->adminAuthorization()->allowsRecord($record, $ability, $fallbackPermission);
    }

    private function adminAuthorization(): AdminAuthorization
    {
        return app(AdminAuthorization::class);
    }
}
