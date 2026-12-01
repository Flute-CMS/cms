<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;

/**
 * Whether this request renders a frozen site (a stored version or a share link) instead of live or draft.
 * The session keeps the share link's id, never its token; expiry and revocation are re-checked on every request.
 */
final class FrozenView
{
    public const VERSION_PARAM = 'studio_version';

    public const SHARE_PARAM = 'studio_share';

    public const SESSION = 'studio.share';

    public function __construct(
        private readonly ShareLinks $links,
    ) {
    }

    public function current(): ?FrozenSite
    {
        if (is_cli() || !function_exists('request') || StudioInjector::skipped(request()->getPathInfo() ?: '/')) {
            return null;
        }

        $mode = StudioInjector::modeOf(StudioInjector::requested());

        if ($mode !== '' && $mode !== StudioInjector::PREVIEW) {
            return null;
        }

        try {
            return $this->version() ?? $this->shared();
        } catch (\Throwable $e) {
            logs()->warning('Studio frozen view skipped: ' . $e->getMessage());

            return null;
        }
    }

    /** @mago-ignore analysis:mixed-method-access — session() is the container's untyped helper */
    public static function remember(int $linkId): void
    {
        session()->set(self::SESSION, $linkId);
    }

    /** @mago-ignore analysis:mixed-assignment */
    private function version(): ?FrozenSite
    {
        $id = request()->query->get(self::VERSION_PARAM);

        if (!is_numeric($id) || !StudioThemeSurface::isEditor()) {
            return null;
        }

        return self::versions()->frozen((int) $id);
    }

    /** @mago-ignore analysis:mixed-method-access,mixed-assignment */
    private function shared(): ?FrozenSite
    {
        $id = session()->get(self::SESSION);

        if (!is_int($id)) {
            return null;
        }

        $link = request()->query->get(self::SHARE_PARAM) === 'off' ? null : $this->links->find($id);

        if ($link === null) {
            session()->remove(self::SESSION);

            return null;
        }

        return $link['versionId'] === null
            ? self::versions()->frozenDraft()
            : self::versions()->frozen($link['versionId'], true);
    }

    /**
     * Looked up only when a frozen view is asked for: SiteVersions reaches SiteView
     * through TextOverrides, so a constructor dependency would be a cycle.
     *
     * @mago-ignore analysis:mixed-return-statement
     */
    private static function versions(): SiteVersions
    {
        return app(SiteVersions::class);
    }
}
