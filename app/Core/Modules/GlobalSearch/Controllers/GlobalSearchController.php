<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Controllers;

use Flute\Core\Modules\GlobalSearch\Providers\GlobalSearchServiceProvider;
use Flute\Core\Modules\GlobalSearch\Services\SearchRegistry;
use Flute\Core\Modules\GlobalSearch\Services\SearchService;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

#[Middleware('throttle')]
class GlobalSearchController extends BaseController
{
    private const MAX_QUERY_LENGTH = 256;

    private const MAX_PROVIDERS = 20;

    private const MAX_LIMIT = 100;

    public function __construct(
        private readonly SearchService $searchService,
        private readonly SearchRegistry $searchRegistry,
    ) {
    }

    #[Route('/api/search/providers', name: 'search.providers', methods: ['GET'])]
    public function providers(): JsonResponse
    {
        if (!GlobalSearchServiceProvider::available()) {
            return response()->json(['providers' => []], 403);
        }

        $providers = [];

        foreach ($this->searchRegistry->enabled() as $provider) {
            $providers[] = [
                'key' => $provider->getKey(),
                // A module may name itself by a translation key (its own setting falls back to one).
                'title' => (string) __($provider->getTitle()),
                'icon' => $provider->getIcon(),
                'iconHtml' => $this->searchService->iconHtml($provider->getIcon() ?? 'sl.linear.magnifer'),
            ];
        }

        return response()->json([
            'providers' => $providers,
        ]);
    }

    #[Route('/api/search/global', name: 'search.global', methods: ['GET'])]
    public function search(FluteRequest $request): JsonResponse
    {
        // The switch hides the trigger; without this the API would still answer a guest.
        if (!GlobalSearchServiceProvider::available()) {
            return response()->json(['query' => '', 'results' => []], 403);
        }

        $q = $this->extractQuery($request);

        if ($q === null) {
            return response()->json([
                'query' => '',
                'results' => [],
                'error' => 'Invalid query',
            ], 400);
        }

        $providers = $this->normalizeProviders($request->input('providers'));
        $limit = $this->normalizeLimit($request->input('limit'));

        try {
            $results =
                trim($q) === '' && $providers !== null
                    ? $this->searchService->browse($providers, $limit)
                    : $this->searchService->search($q, $providers, $limit);

            return response()->json([
                'query' => mb_substr(trim($q), 0, 128, 'UTF-8'),
                'results' => $results,
            ]);
        } catch (Throwable $e) {
            logs('modules')->error("Search failed: {$e->getMessage()}");

            return response()->json([
                'query' => mb_substr(trim($q), 0, 128, 'UTF-8'),
                'results' => [],
                'error' => 'Search temporarily unavailable',
            ], 500);
        }
    }

    private function extractQuery(FluteRequest $request): ?string
    {
        $q = $request->input('q') ?? $request->input('query');

        if ($q === null) {
            return '';
        }

        if (!is_string($q) && !is_numeric($q)) {
            return null;
        }

        $q = (string) $q;

        if (mb_strlen($q, 'UTF-8') > self::MAX_QUERY_LENGTH) {
            $q = mb_substr($q, 0, self::MAX_QUERY_LENGTH, 'UTF-8');
        }

        return $q;
    }

    private function normalizeProviders(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            if (mb_strlen($value, 'UTF-8') > 500) {
                return null;
            }
            $value = array_map('trim', explode(',', $value));
        }

        if (!is_array($value)) {
            return null;
        }

        $normalized = [];
        $seen = [];
        foreach ($value as $v) {
            if (!is_string($v)) {
                continue;
            }

            $v = trim($v);

            if ($v === '' || mb_strlen($v, 'UTF-8') > 64) {
                continue;
            }

            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $v)) {
                continue;
            }

            if (isset($seen[$v])) {
                continue;
            }

            $seen[$v] = true;
            $normalized[] = $v;

            if (count($normalized) >= self::MAX_PROVIDERS) {
                break;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    private function normalizeLimit(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        $limit = (int) $value;

        if ($limit < 1) {
            return 1;
        }

        if ($limit > self::MAX_LIMIT) {
            return self::MAX_LIMIT;
        }

        return $limit;
    }
}
