<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Flute\Core\ModulesManager\ModuleInformation;
use Throwable;

/**
 * Seeds the PermissionRegistry from core and module sources; module permissions merge from module.json and `permissions()`.
 *
 * Orphaned permissions (their module is gone) are marked, never auto-deleted; a malformed entry is skipped.
 */
final class PermissionSync
{
    public function __construct(
        private readonly PermissionRegistry $registry,
    ) {
    }

    public function seedCore(): void
    {
        $this->registry->registerMany(CorePermissions::declarations());
    }

    /**
     * Syncs the permissions declared by one active module into the registry.
     *
     * Core entries are immutable from a module's perspective:
     * a module MUST NOT overwrite a core permission's declaration — in
     * particular its `implies` — because that would silently re-grant a new
     * privilege to every user already holding the (legitimately-granted) core
     * permission. Such a collision is rejected and logged; the module's own
     * non-colliding permissions still sync; only the bad entry is skipped.
     *
     * @return list<string> the permission names contributed by this module
     */
    public function syncModule(ModuleInformation $module): array
    {
        $contributed = [];
        $source = $module->key;

        foreach ($this->collectModuleDeclarations($module) as $declaration) {
            $declaration['source'] = $source;
            $declaration['orphaned'] = false;

            $name = trim((string) ( $declaration['name'] ?? '' ));
            if ($name === '') {
                continue;
            }

            $existing = $this->registry->get($name);
            if ($existing !== null && $existing['source'] === 'core') {
                if (function_exists('logs')) {
                    logs('modules')->warning(
                        "PermissionSync: module '{$source}' tried to redeclare core permission '{$name}' — rejected (core is immutable).",
                    );
                }

                continue;
            }

            // Per-entry isolation: a single malformed declaration (e.g. a
            // non-scalar that slipped through into `implies`) must be skipped and
            // logged, not fatal to the rest of the module's — and other modules' —
            // permissions (fail-closed for the bad entry only, invariant I2).
            try {
                $this->registry->register($declaration);
                $contributed[] = $name;
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs('modules')->warning(
                        "PermissionSync: module '{$source}' permission '{$name}' failed to register — skipped: "
                            . $e->getMessage(),
                    );
                }
            }
        }

        return $contributed;
    }

    /**
     * Marks every registered permission whose declaring module source is not in
     * the live set of module keys as orphaned (keep, do not delete).
     *
     * @param array<int, string> $liveModuleKeys
     */
    public function markOrphans(array $liveModuleKeys): void
    {
        $live = array_fill_keys(array_map('strval', $liveModuleKeys), true);

        foreach ($this->registry->all() as $name => $declaration) {
            $sourceKey = $declaration['source'];

            if ($sourceKey === 'core' || isset($live[$sourceKey])) {
                continue;
            }

            $this->registry->markOrphaned($name);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectModuleDeclarations(ModuleInformation $module): array
    {
        $declarations = $module->permissions;

        foreach ($module->providers as $providerClass) {
            $declarations = array_merge($declarations, $this->providerDeclarations($providerClass));
        }

        return $declarations;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function providerDeclarations(mixed $providerClass): array
    {
        if (!is_string($providerClass) || $providerClass === '' || !method_exists($providerClass, 'permissions')) {
            return [];
        }

        try {
            $declarations = $providerClass::permissions();
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs('modules')->warning(
                    "PermissionSync: {$providerClass}::permissions() threw — skipped: " . $e->getMessage(),
                );
            }

            return [];
        }

        if (!is_iterable($declarations)) {
            return [];
        }

        $result = [];
        foreach ($declarations as $declaration) {
            if (is_array($declaration)) {
                $result[] = $declaration;
            } elseif (is_object($declaration)) {
                $result[] = (array) $declaration;
            }
        }

        return $result;
    }
}
