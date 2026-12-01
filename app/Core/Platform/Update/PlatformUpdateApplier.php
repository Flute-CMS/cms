<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Core\ModulesManager\Exceptions\ModuleUpdateNotUndoneException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Update\Package\IonCubePaths;

final class PlatformUpdateApplier
{
    private ModuleArchiveInstaller $archive;

    /** @var array<int,string> migrations runHooks() applied, so a failed apply undoes only those. */
    private array $appliedMigrations = [];

    private ?string $previousVersion = null;

    public function __construct()
    {
        $this->archive = app(ModuleArchiveInstaller::class);
    }

    /** @return array{ok: bool, message: string} */
    public function apply(string $type, string $slug, string $sourceDir, string $action): array
    {
        $targetDir = $this->targetDirectory($type, $slug);
        $backupDir = $this->makeBackupPath($slug);

        $hadExisting = is_dir($targetDir);
        $this->previousVersion = $type === 'module' ? $this->installedVersion($slug) : null;
        if ($hadExisting && !$this->moveDirectory($targetDir, $backupDir)) {
            return ['ok' => false, 'message' => 'Failed to back up existing package'];
        }

        if (!$this->moveDirectory($sourceDir, $targetDir)) {
            if ($hadExisting) {
                $this->moveDirectory($backupDir, $targetDir);
            }

            return ['ok' => false, 'message' => 'Failed to install new package files'];
        }

        try {
            if ($type === 'module') {
                IonCubePaths::includeForInstall($targetDir);
                if ($hadExisting) {
                    ModuleMigrator::carryMigrations($backupDir, $targetDir);
                }
            }

            $this->runHooks($type, $slug, $action);
        } catch (\Throwable $e) {
            $schemaUndone = $this->rollback($type, $slug, $targetDir, $backupDir, $hadExisting);
            logs('platform')->error('Platform apply failed, rolled back', [
                'slug' => $slug,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => $schemaUndone && !$e instanceof ModuleUpdateNotUndoneException
                    ? __('admin-marketplace.errors.apply_failed', ['reason' => self::reason($e)])
                    : __('admin-marketplace.errors.apply_not_undone', [
                        'reason' => self::reason(
                            $e instanceof ModuleUpdateNotUndoneException ? $e->getPrevious() ?? $e : $e,
                        ),
                    ]),
            ];
        }

        if ($hadExisting && is_dir($backupDir)) {
            $this->archive->keepReplaced(
                $backupDir,
                storage_path('backup/' . ( $type === 'theme' ? 'themes' : 'modules' ) . '/' . $slug),
            );
        }

        return ['ok' => true, 'message' => 'Applied successfully'];
    }

    private static function reason(\Throwable $e): string
    {
        return ModuleLicence::isLicenceError($e) ? __('admin-marketplace.state.unlicensed') : $e->getMessage();
    }

    private function runHooks(string $type, string $slug, string $action): void
    {
        if ($type === 'theme') {
            app(ThemeManager::class)->register($slug);
            $this->clearThemeCaches();

            return;
        }

        $this->appliedMigrations = [];
        $this->appliedMigrations = app(ModuleMigrator::class)->apply($slug);

        $moduleManager = app(ModuleManager::class);
        $moduleManager->refreshModules();

        $module = $moduleManager->getModule($slug);
        $actions = app(ModuleActions::class);

        // The same version fetched for another PHP: its code does not load in this process and has nothing new to run.
        if ($action === 'update' && $module->licenceWithheld && $module->version === $this->previousVersion) {
            return;
        }

        if ($action === 'update') {
            $actions->updateModule($module, $moduleManager);
        } else {
            $actions->installModule($module, $moduleManager);
        }
    }

    /** @return bool whether every migration this apply ran was undone */
    private function rollback(string $type, string $slug, string $targetDir, string $backupDir, bool $hadExisting): bool
    {
        $schemaUndone = true;
        if ($type === 'module') {
            try {
                // Never the whole directory: on an update that would drop the module's live tables.
                $undone = app(ModuleMigrator::class)->rollbackApplied($slug, $this->appliedMigrations);
                $schemaUndone = count($undone) === count($this->appliedMigrations);
            } catch (\Throwable $e) {
                $schemaUndone = false;
                logs()->warning($e);
            }
        }

        if (is_dir($targetDir)) {
            $this->archive->recursiveDelete($targetDir);
        }

        if ($hadExisting && is_dir($backupDir)) {
            $this->moveDirectory($backupDir, $targetDir);
        }

        if ($type === 'module') {
            try {
                if ($this->previousVersion !== null) {
                    app(ModuleManager::class)->recordInstalledVersion($slug, $this->previousVersion);
                }
                app(ModuleManager::class)->refreshModules();
            } catch (\Throwable $e) {
                logs()->warning($e);
            }
        } else {
            $this->clearThemeCaches();
        }

        return $schemaUndone;
    }

    private function installedVersion(string $slug): ?string
    {
        $manager = app(ModuleManager::class);

        return $manager->issetModule($slug) ? $manager->getModule($slug)->installedVersion : null;
    }

    private function clearThemeCaches(): void
    {
        try {
            template()->getTemplateAssets()->clearStyleCache();
        } catch (\Throwable $e) {
            logs()->warning($e);
        }
    }

    private function targetDirectory(string $type, string $slug): string
    {
        $root = $type === 'theme' ? path('app/Themes') : path('app/Modules');

        return $root . DIRECTORY_SEPARATOR . $slug;
    }

    private function makeBackupPath(string $slug): string
    {
        $dir = storage_path('backup/platform');
        if (!is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }

        return $dir . DIRECTORY_SEPARATOR . $slug . '_' . date('Y-m-d_H-i-s');
    }

    private function moveDirectory(string $from, string $to): bool
    {
        if (!is_dir($from)) {
            return false;
        }

        $parent = dirname($to);
        if (!is_dir($parent)) {
            mkdir($parent, 0o755, true);
        }

        if (is_dir($to)) {
            $this->archive->recursiveDelete($to);
        }

        // A relative link moved under another parent would point elsewhere: it moves as an absolute one.
        $linked = is_link($from) ? realpath($from) : false;
        if ($linked !== false) {
            return @symlink($linked, $to) && unlink($from);
        }

        if (@rename($from, $to)) {
            return true;
        }

        // Another filesystem: copy beside the target first, so a failed copy leaves no partial package at $to.
        $staging = $parent . '/.incoming-' . bin2hex(random_bytes(6));
        try {
            $this->archive->recursiveCopy($from, $staging);
        } catch (\Throwable $e) {
            $this->archive->recursiveDelete($staging);
            logs('platform')->error('Platform package copy failed: ' . $e->getMessage());

            return false;
        }

        if (!rename($staging, $to)) {
            $this->archive->recursiveDelete($staging);

            return false;
        }
        $this->archive->recursiveDelete($from);

        return true;
    }
}
