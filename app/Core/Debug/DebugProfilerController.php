<?php

declare(strict_types = 1);

namespace Flute\Core\Debug;

use Flute\Core\Debug\Profiler\Profiler;
use Flute\Core\Debug\Profiler\ProfileSummary;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the profiler UI. Dev-only: returns 404 whenever debug mode is off.
 */
final class DebugProfilerController extends BaseController
{
    /**
     * Stored-request list with status filters and search.
     */
    #[Route(uri: '/_profiler', methods: ['GET'], name: 'debug.profiler.home')]
    public function profilerHome(): Response
    {
        if (!$this->profilerEnabled()) {
            return response()->make('', Response::HTTP_NOT_FOUND);
        }

        // No token = the request list; each row opens /_profiler/{token}.
        return $this->renderProfiler(null);
    }

    /**
     * Profiler page for one stored profile.
     */
    #[Route(uri: '/_profiler/{token}', methods: ['GET'], name: 'debug.profiler.show')]
    public function profilerShow(string $token): Response
    {
        if (!$this->profilerEnabled()) {
            return response()->make('', Response::HTTP_NOT_FOUND);
        }

        return $this->renderProfiler($token);
    }

    /**
     * Compact JSON of one stored profile for the dev indicator panel.
     */
    #[Route(uri: '/_profiler/{token}/summary', methods: ['GET'], name: 'debug.profiler.summary')]
    public function profilerSummary(string $token): Response
    {
        if (!$this->profilerEnabled()) {
            return response()->make('', Response::HTTP_NOT_FOUND);
        }

        $profile = Profiler::instance()->getStorage()->read($token);
        if ($profile === null) {
            return response()->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(ProfileSummary::of($profile, true), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    /**
     * Debug mode alone is not enough (development_mode short-circuits debug_ips): stored profiles carry other visitors' requests, so access also needs a superuser session or a debug_ips match.
     */
    private function profilerEnabled(): bool
    {
        if (!function_exists('is_debug') || !is_debug()) {
            return false;
        }

        $debugIps = config('app.debug_ips');

        return (
            is_array($debugIps)
            && $debugIps !== []
            && in_array(request()->ip(), $debugIps, true)
            || user()->can('admin.boss')
        );
    }

    private function renderProfiler(?string $token): Response
    {
        $query = (string) request()->query->get('q', '');
        $panel = (string) request()->query->get('panel', '');

        $profiler = Profiler::instance();
        $storage = $profiler->getStorage();

        template()->addNamespace('profiler', __DIR__ . '/Profiler/View');

        $history = $storage->find(50, $query);
        $profile = $token !== null && $token !== '' ? $storage->read($token) : null;
        $collectors = $profile !== null ? $profiler->collectorsFromProfile($profile) : [];

        $active = null;
        foreach ($collectors as $collector) {
            if ($collector->getName() === $panel) {
                $active = $collector;
                break;
            }
        }
        if ($active === null && $collectors !== []) {
            $active = $collectors[0];
        }

        $css = @file_get_contents(__DIR__ . '/Profiler/View/profiler.css') ?: '';

        $html = (string) render('profiler::page', [
            'profile' => $profile,
            'collectors' => $collectors,
            'activeCollector' => $active,
            'history' => $history,
            'token' => $profile?->getToken() ?? '',
            'query' => $query,
            'profilerCss' => $css,
            'fluteLogo' => self::fluteLogoPair(20),
        ]);

        return response()->make($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Both logo artworks; profiler.css shows the one that matches [data-theme]. */
    private static function fluteLogoPair(int $size): string
    {
        $out = '';
        foreach (['dark' => 'logo.svg', 'light' => 'logo-light.svg'] as $on => $file) {
            $svg = (string) @file_get_contents(public_path('assets/img/' . $file));
            if ($svg === '') {
                continue;
            }
            $svg = preg_replace('/\swidth="\d+(?:\.\d+)?"/', ' width="' . $size . '"', $svg, 1) ?? $svg;
            $svg = preg_replace('/\sheight="\d+(?:\.\d+)?"/', ' height="' . $size . '"', $svg, 1) ?? $svg;
            // Unique gradient ids per copy: both sit in one DOM.
            $svg = str_replace('_1961_548', '_flutewdt_' . $on[0], $svg);
            $out .= '<span class="sf-toolbar-logo sf-toolbar-logo--on-' . $on . '">' . $svg . '</span>';
        }

        return $out;
    }
}
