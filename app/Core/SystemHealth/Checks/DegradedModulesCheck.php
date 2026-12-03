<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class DegradedModulesCheck implements HealthProbe
{
    public function key(): string
    {
        return 'modules.degraded';
    }

    public function check(): HealthResult
    {
        $degraded = ModuleRegister::getDegradedModules();
        if ($degraded === []) {
            return HealthResult::ok('', ['reason' => 'ok']);
        }

        $reason = 'failed';
        foreach ($degraded as $error) {
            if (preg_match('/FLUTE_LICENSE_ERROR ([a-z_]+)/', $error, $match) === 1) {
                $reason = self::licenseReason($match[1]);
                break;
            }
        }

        return HealthResult::warn('modules failed to boot: ' . implode(', ', array_keys($degraded)), [
            'reason' => $reason,
            'modules' => implode(', ', array_keys($degraded)),
        ]);
    }

    /** Codes a module package's licence guard throws with. */
    private static function licenseReason(string $code): string
    {
        return match ($code) {
            'domain_mismatch' => 'license_domain',
            'installation_not_activated', 'installation_revoked' => 'license_inactive',
            'module_not_licensed' => 'license_missing',
            'sodium_required' => 'license_sodium',
            'server_mismatch' => 'license_server',
            'fileinode_required', 'unsupported_extension' => 'license_php',
            default => 'license_unavailable',
        };
    }
}
