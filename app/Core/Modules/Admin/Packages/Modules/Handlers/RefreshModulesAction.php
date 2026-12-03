<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Runtime\WorkerRuntime;

/**
 * Re-scans the filesystem for modules and clears the cache. Toolbar action, no record.
 */
final class RefreshModulesAction
{
    private const STAMP = 'admin.modules.files_stamp';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $manager = app(ModuleManager::class);
        $manager->clearCache();
        $changed = $this->filesChanged();
        $manager->refreshModules(filesChanged: $changed);
        // Classes a resident worker already loaded stay in it whatever opcache holds.
        if ($changed && defined('FLUTE_WORKER') && FLUTE_WORKER) {
            WorkerRuntime::restartAll();
        }

        return ActionResult::make()
            ->toast(__('admin-modules.messages.list_updated'), 'success')
            ->reload('modules-table');
    }

    /**
     * A module uploaded over FTP is on disk but not in opcache, which production runs without timestamp checks.
     * Its code is recompiled only when the files differ from the last scan: a reset costs every compiled file.
     */
    private function filesChanged(): bool
    {
        $stamp = self::stamp(path('app/Modules'));
        $changed = cache()->get(self::STAMP) !== $stamp;
        cache()->set(self::STAMP, $stamp);

        return $changed;
    }

    /** A module folder may be a link to a working copy: its target is scanned, and a new target changes the stamp. */
    private static function stamp(string $root): string
    {
        if (!is_dir($root)) {
            return '';
        }

        clearstatcache();
        $stamp = hash_init('xxh128');
        foreach (scandir($root) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $real = realpath($root . DIRECTORY_SEPARATOR . $item);
            hash_update($stamp, $item . '>' . ( $real === false ? '' : $real ) . "\n");
            if ($real === false || !is_dir($real)) {
                continue;
            }

            // Links inside a module are not followed: one may point back up and loop.
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $real,
                \FilesystemIterator::SKIP_DOTS,
            ));
            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    hash_update($stamp, $file->getPathname() . ':' . $file->getMTime() . ':' . $file->getSize() . "\n");
                }
            }
        }

        return hash_final($stamp);
    }
}
