<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Services\Concerns;

use Flute\Core\Optimize\CompiledPaths;

trait HandlesPageCache
{
    private function canUseRenderedPageCache(): bool
    {
        return (
            !is_cli()
            && !is_admin_path()
            && $this->currentPage !== null
            && !$this->request->query->has('editMode')
            && !$this->userService->isLoggedIn()
        );
    }

    private function readRenderedPageCache(): ?string
    {
        $file = $this->getRenderedPageCacheFile();
        if (!is_file($file)) {
            return null;
        }

        $ttl = (int) ( config('page.rendered_cache_ttl') ?? self::RENDERED_PAGE_CACHE_TIME );
        if ($ttl <= 0 || ( time() - ( @filemtime($file) ?: 0 ) ) > $ttl) {
            return null;
        }

        $content = @file_get_contents($file);

        if ($content === false) {
            return null;
        }

        $metaFile = $file . '.meta.php';
        $meta = is_file($metaFile) ? @include $metaFile : [];
        if ((bool) ( is_array($meta) ? $meta['global_content_rendered'] ?? false : false )) {
            $this->globalContentRendered = true;
        } elseif (str_contains($content, '<!-- __FLUTE_GLOBAL_CONTENT__ -->')) {
            $this->globalContentRendered = true;
        }

        return $content;
    }

    private function writeRenderedPageCache(string $content): void
    {
        // Written only from a visitor with no session: their CSRF tokens are stateless and fit every guest who reads it.
        if (
            !$this->canUseRenderedPageCache()
            || $content === ''
            || $this->request->hasSessionCookie()
            || session_status() === PHP_SESSION_ACTIVE
        ) {
            return;
        }

        $file = $this->getRenderedPageCacheFile();

        try {
            CompiledPaths::writeAtomic($file, $content);
            CompiledPaths::writeAtomic(
                $file . '.meta.php',
                '<?php return ' . var_export(['global_content_rendered' => $this->globalContentRendered], true) . ';',
            );
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — Cache write is best-effort.
        }
    }

    private function getRenderedPageCacheFile(): string
    {
        $device = $this->getRequestDeviceSegment();
        $pageId = $this->currentPage->id ?? 'none';
        $route = $this->currentPage->route ?? $this->request->getPathInfo();
        $key = sha1(implode('|', [
            app()->getLang(),
            $device,
            (string) $pageId,
            (string) $route,
        ]));

        return storage_path("app/cache/page-rendered/{$key}.html");
    }

    private function getRequestDeviceSegment(): string
    {
        $userAgent = $this->request->headers->get('User-Agent', '');
        $isMobile = (bool) preg_match('/Mobile|Android.*Mobile|iPhone|iPod/i', $userAgent);
        if ($isMobile) {
            return 'mobile';
        }

        $isTablet = (bool) preg_match('/iPad|Android|Tablet/i', $userAgent);

        return $isTablet ? 'tablet' : 'desktop';
    }

    public function clearRenderedPageCache(): void
    {
        foreach (glob(storage_path('app/cache/page-rendered/*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
