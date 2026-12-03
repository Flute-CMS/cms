<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions\Concerns;

use Flute\Core\Template\Template;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Flushes translation and asset caches so module install, update or removal takes effect now. The action restarts
 * the server workers after it, once everything is written (a resident worker keeps the module's old classes).
 */
trait FlushesTranslationCache
{
    protected function flushCompiledTranslations(): void
    {
        \Flute\Core\Cache\SWRQueue::flush();

        if (function_exists('cache_bump_epoch')) {
            cache_bump_epoch();
        }

        if (function_exists('cache')) {
            try {
                $translationCache = new \Flute\Core\Modules\Translation\Services\TranslationCache(
                    new \Flute\Core\Modules\Translation\Services\TranslationFilesystem(),
                );
                $translationCache->flushAll((array) config('lang.available', []));
            } catch (\Throwable $e) {
                logs()->warning($e);
            }
        }

        $this->flushAssetCaches();

        \Flute\Core\Support\StoragePermissionFixer::fixAfterModuleAction(BASE_PATH);

        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }
    }

    protected function flushAssetCaches(): void
    {
        $filesystem = new Filesystem();

        // Outdated, never deleted: pages already sent still name these files, and a 404 there is an unstyled site.
        foreach (['assets/css/cache', 'assets/js/cache'] as $dir) {
            if (!is_dir(public_path($dir))) {
                continue;
            }

            foreach (Finder::create()->files()->in(public_path($dir))->ignoreUnreadableDirs() as $file) {
                @touch($file->getPathname(), 1);
            }
        }

        $viewFiles = glob(Template::compiledDirectory() . '/*');
        if ($viewFiles) {
            $filesystem->remove($viewFiles);
        }
    }
}
