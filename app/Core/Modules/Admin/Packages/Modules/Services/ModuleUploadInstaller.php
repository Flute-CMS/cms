<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Services;

use Flute\Admin\Packages\Modules\Support\ModuleDeployAuditor;
use Flute\Core\App;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleUpdateNotUndoneException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Throwable;

/**
 * Installs or updates a module from a ZIP. All checks run before app/Modules is touched; installed modules stay disabled.
 */
final class ModuleUploadInstaller
{
    public const REQUIRED_MODULE_FILES = ['module.json'];

    public const REQUIRED_MODULE_JSON_FIELDS = ['name', 'version'];

    public function __construct(
        private readonly ModuleArchiveInstaller $archive = new ModuleArchiveInstaller(),
    ) {
    }

    /**
     * @return array{key: string, name: string, status: string, settings: string, updated: bool}
     * @throws ArchiveInstallException translated, user-facing reason
     */
    public function install(string $zipPath, bool $allowUpdate = false): array
    {
        if (!$this->archive->isValidZipArchive($zipPath)) {
            throw ArchiveInstallException::of('invalid_zip');
        }

        $extractPath = $this->archive->prepareTemporaryDirectory(
            'app/temp/modules/extract_' . bin2hex(random_bytes(6)),
        );

        try {
            if (!$this->archive->extractArchive($zipPath, $extractPath)) {
                throw ArchiveInstallException::of('extract_failed');
            }

            /** @var string|null $moduleDir */
            $moduleDir = $this->archive->findModuleDirectory($extractPath);
            if ($moduleDir === null) {
                throw ArchiveInstallException::of('no_manifest');
            }

            /** @var array<string, mixed>|false $info */
            $info = $this->archive->validateModuleJson($moduleDir . '/module.json', self::REQUIRED_MODULE_JSON_FIELDS);
            if ($info === false) {
                throw ArchiveInstallException::of('invalid_module_json');
            }

            return $this->put($moduleDir, $info, $allowUpdate);
        } finally {
            $this->archive->recursiveDelete($extractPath);
        }
    }

    /**
     * @param array<string, mixed> $info validated module.json
     * @return array{key: string, name: string, status: string, settings: string, updated: bool}
     */
    private function put(string $moduleDir, array $info, bool $allowUpdate): array
    {
        // validateModuleJson() guarantees scalar name/key.
        /** @var scalar $rawKey */
        $rawKey = $info['key'] ?? $info['name'];
        /** @var scalar $rawName */
        $rawName = $info['name'];
        $key = trim((string) $rawKey);
        $name = __((string) $rawName);
        /** @var ModuleManager $manager */
        $manager = app(ModuleManager::class);

        $previous = $manager->issetModule($key) ? $manager->getModule($key)->status : ModuleManager::NOTINSTALLED;
        $updating = $previous !== ModuleManager::NOTINSTALLED;
        if ($updating && !$allowUpdate) {
            throw ArchiveInstallException::of('already_installed', ['name' => $name], 'verify', 409);
        }

        $deps = $info['dependencies'] ?? [];
        $this->checkRequirements(is_array($deps) ? $deps : [], $manager);

        // No policy is registered for ModuleInformation: this falls back to admin.boss.
        /** @var ModuleInformation $record */
        $record = $this->archive->createTempModuleInfo($info);
        /** @var AdminAuthorization $authz */
        $authz = app(AdminAuthorization::class);
        if (!$authz->allowsRecord($record, 'modules.install', 'admin.boss')) {
            throw ArchiveInstallException::of('forbidden', [], 'verify', 403);
        }

        $target = path('app/Modules/' . $key);

        try {
            ModuleMigrator::carryMigrations($target, $moduleDir);
            $module = $this->archive->replaceDirectory(
                $moduleDir,
                $target,
                static function () use ($manager, $key, $updating) {
                    $manager->refreshModules();
                    $module = $manager->getModule($key);
                    /** @var ModuleActions $actions */
                    $actions = app(ModuleActions::class);
                    $updating ? $actions->updateModule($module, $manager) : $actions->installModule($module, $manager);

                    return $module;
                },
                storage_path('backup/modules/' . $key),
            );
        } catch (ModuleDependencyException $e) {
            $manager->refreshModules();

            throw ArchiveInstallException::of('dependency_missing', ['detail' => $e->getMessage()], 'install');
        } catch (ModuleUpdateNotUndoneException $e) {
            $manager->refreshModules();
            logs('modules')->error($e->getMessage(), ['module' => $key, 'exception' => $e]);

            throw ArchiveInstallException::of('update_not_undone', [], 'install', 500);
        } catch (Throwable $e) {
            $manager->refreshModules();
            logs('modules')->error('Module installation error: ' . $e->getMessage(), [
                'module' => $key,
                'exception' => $e,
            ]);

            throw ArchiveInstallException::of('install_failed', [], 'install', 500);
        }

        ( new ModuleDeployAuditor() )->record(
            $updating ? 'admin.module.upload_updated' : 'admin.module.upload_installed',
            $key,
            ['source' => 'archive_upload'],
        );

        return [
            'key' => $key,
            'name' => $name,
            'status' => $updating ? $previous : ModuleManager::DISABLED,
            'settings' => $module->settings,
            'updated' => $updating,
        ];
    }

    /**
     * The engine's own dependency check, run before any file lands in app/Modules.
     * PHP/Flute versions get their own code: the fix is upgrading, not installing.
     *
     * @param array<array-key, mixed> $deps module.json "dependencies"
     */
    private function checkRequirements(array $deps, ModuleManager $manager): void
    {
        $versions = new ModuleCompatibilityChecker();
        if ($versions->targetsFlute1($deps['flute'] ?? null)) {
            throw ArchiveInstallException::of('needs_adaptation');
        }

        foreach (['php' => PHP_VERSION, 'flute' => App::VERSION] as $what => $have) {
            $need = $deps[$what] ?? null;
            if (is_scalar($need) && !$versions->satisfiesVersionConstraint($have, (string) $need)) {
                throw ArchiveInstallException::of('incompatible_version', [
                    'requirement' => ( $what === 'php' ? 'PHP ' : 'Flute ' ) . (string) $need,
                    'current' => $have,
                ]);
            }
        }

        /** @var ThemeManager $themes */
        $themes = app(ThemeManager::class);

        try {
            $manager->getModuleDependencies()->checkDependencies($deps, $manager->getActive(), $themes->getThemeInfo());
        } catch (ModuleDependencyException $e) {
            throw ArchiveInstallException::of('dependency_missing', ['detail' => $e->getMessage()]);
        }
    }
}
