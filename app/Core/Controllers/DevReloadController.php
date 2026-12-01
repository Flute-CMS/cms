<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Support\BaseController;
use Flute\Core\Support\DevReloadStampScanner;
use Flute\Core\Template\TemplateAssets;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dev-only live-reload backend: GET /_dev/reload-stamp returns {"style", "markup", "script"} mtimes.
 * The client hot-swaps CSS on style, replaces <body> children on markup, and fully reloads on script
 * (imperative JS cannot be hot-swapped without double-binding listeners).
 * Answered before boot by bootstrap/dev-reload-gate.php; this is the framework fallback and the only handler of ?recompile=1.
 *
 * Long-poll: ?wait=1 holds the request until a stamp grows; single-worker `php -S` gets lp:false and polls instead.
 *
 * Hard-gated behind is_development(): a second guard returns 404 here. No throttle, since the poll is sub-second.
 */
final class DevReloadController extends BaseController
{
    /**
     * Long-poll parameters. MAX stays well under typical max_execution_time (30 s).
     */
    private const LONG_POLL_TICK_MS = 200;

    private const LONG_POLL_MAX_MS = 8000;

    public function stamp(): Response
    {
        $debugIps = config('app.debug_ips');
        if (
            !is_development()
            || !DevReloadStampScanner::clientAllowed(
                (string) request()->getClientIp(),
                is_array($debugIps) ? $debugIps : [],
            )
        ) {
            return response()->make('', Response::HTTP_NOT_FOUND);
        }

        $query = request()->query;

        // Explicit recompile request from the client after it detected a style change —
        // re-warms the theme SCSS bundles so the on-disk CSS artifact is fresh BEFORE the
        // client bumps the stylesheet `?v=` query.
        $scssError = null;
        $cssReady = false;
        if ($query->get('recompile') === '1') {
            $scssError = $this->recompileStyles();
            $cssReady = true;
        }

        [$style, $markup, $script, $styleFile, $markupFile, $scriptFile] = DevReloadStampScanner::scan();

        // Framework fallback: the bootstrap gate normally serves long-poll; held only when stamps are sent.
        if ($query->get('wait') === '1' && DevReloadStampScanner::longPollSupported()) {
            $knownStyle = (int) $query->get('style', 0);
            $knownMarkup = (int) $query->get('markup', 0);
            $knownScript = (int) $query->get('script', 0);

            // Holding a request while owning the session lock would freeze every other request
            // from the same browser (page loads, /wire) for up to MAX ms — release it first.
            try {
                session()->close();
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a session that cannot close holds no lock to release.
            }
            @set_time_limit((int) ceil(self::LONG_POLL_MAX_MS / 1000) + 20);

            $deadline = microtime(true) + ( self::LONG_POLL_MAX_MS / 1000 );
            while (
                $style <= $knownStyle
                && $markup <= $knownMarkup
                && $script <= $knownScript
                && microtime(true) < $deadline
            ) {
                usleep(self::LONG_POLL_TICK_MS * 1000);
                [$style, $markup, $script, $styleFile, $markupFile, $scriptFile] = DevReloadStampScanner::scan();
            }

            // Recompile before responding so the client swaps CSS without another round-trip.
            if ($style > $knownStyle) {
                $scssError = $this->recompileStyles();
                $cssReady = true;
            }
        }

        return json(
            [
                'style' => $style,
                'markup' => $markup,
                'script' => $script,
                // Newest-mtime file per category; the dev client shows it as 'what changed'.
                'styleFile' => $styleFile,
                'markupFile' => $markupFile,
                'scriptFile' => $scriptFile,
                'styleEditor' => DevReloadStampScanner::editorUri($styleFile),
                'markupEditor' => DevReloadStampScanner::editorUri($markupFile),
                'scriptEditor' => DevReloadStampScanner::editorUri($scriptFile),
                'scssError' => $scssError,
                // Set when SCSS was recompiled in this response: the client may swap <link> at once.
                'cssReady' => $cssReady,
                // The client switches from interval polling to ?wait=1 only when this is true.
                'lp' => DevReloadStampScanner::longPollSupported(),
            ],
            Response::HTTP_OK,
            [
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ],
        );
    }

    /**
     * Returns the SCSS compile error message, or null on success. On failure the last good CSS stays on disk.
     */
    private function recompileStyles(): ?string
    {
        try {
            // Template registers theme SCSS appends in its constructor; without building it, the warm writes to a different cacheKey.
            app(\Flute\Core\Template\Template::class);

            $assets = app(TemplateAssets::class);
            // Not forced: rebuilds only the bundle whose sources changed; forcing both doubles the wait.
            $assets->warmCoreScssBundles(['main', 'admin']);

            return $assets->getLastScssError();
        } catch (\Throwable $e) {
            // Never let a compile error break the poll loop; the page render surfaces it.
            return $e->getMessage();
        }
    }
}
