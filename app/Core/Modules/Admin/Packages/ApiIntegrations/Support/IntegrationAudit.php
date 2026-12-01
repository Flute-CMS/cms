<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Support;

use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Fail-soft audit trail for OAuth client and webhook changes: never alters the mutation, never records secret material.
 */
final class IntegrationAudit
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function record(string $action, string $entityType, ?int $entityId, array $payload): void
    {
        try {
            app(AuditLogService::class)->record($action, $entityType, $entityId, $payload);
        } catch (Throwable $e) {
            logs('security')->warning($action . ' audit hook failed: ' . $e->getMessage());
        }
    }
}
