<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Search\Controllers;

use Flute\Core\Modules\GlobalSearch\Providers\GlobalSearchServiceProvider;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

class SearchController extends BaseController
{
    public function search(FluteRequest $request, string $value): JsonResponse
    {
        if (!GlobalSearchServiceProvider::available()) {
            return $this->json([], 403);
        }

        $value = trim($value);

        if ($value === '' || mb_strlen($value) > 128) {
            return $this->json(['error' => 'Invalid query'], 422);
        }

        $viewer = user()->getCurrentUser()->id ?? 'guest';
        $cacheKey = 'api.search.results.' . $viewer . '.' . sha1(mb_strtolower($value));
        $results = cache()->callback($cacheKey, static fn() => app('search')->emit($value), 30);

        return response()->json($results);
    }
}
