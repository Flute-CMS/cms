<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Controllers\Concerns;

use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/**
 * Layout endpoints for the widget controller; relies on its $validator and $pageManager and BaseController's json()/toast()/handleError().
 */
trait HandlesLayoutRequests
{
    /**
     * @param FluteRequest $fluteRequest The incoming request containing the path and scope.
     */
    #[Get('get-layout', name: 'pages.getLayout')]
    public function getLayout(FluteRequest $fluteRequest): JsonResponse
    {
        $scope = $fluteRequest->query->get('scope', 'local');

        if ($scope === 'global') {
            try {
                $layout = $this->pageManager->getGlobalLayout();

                return $this->json([
                    'layout' => $layout,
                    'scope' => 'global',
                ], 200);
            } catch (Throwable $e) {
                logs()->error('Failed to retrieve global layout: ' . $e->getMessage());

                return $this->handleError($e, 'Failed to retrieve global layout');
            }
        }

        $rules = [
            'path' => 'string',
        ];

        $path = $fluteRequest->query->get('path');
        if ($path === null || $path === '') {
            $path = $fluteRequest->request->get('path', '');
        }
        if ($path === null || $path === '') {
            $path = $fluteRequest->attributes->get('path', '');
        }
        if ($path === null || $path === '') {
            $referer = $fluteRequest->getReferer();
            if ($referer) {
                $pathFromReferer = parse_url($referer, PHP_URL_PATH);
                if (is_string($pathFromReferer) && $pathFromReferer !== '') {
                    $path = $pathFromReferer;
                }
            }
        }
        if ($path === null || $path === '') {
            $path = '/';
        }

        if (!$this->validator->validate(['path' => $path], $rules)) {
            $errors = collect($this->validator->getErrors()->getMessages());
            $firstError = $errors->first()[0] ?? 'Invalid input.';

            return $this->json([
                'error' => $firstError,
                'errors' => $errors->toArray(),
            ], 422);
        }

        try {
            $layout = $this->pageManager->getLayoutForPath($path);

            return $this->json([
                'layout' => $layout,
                'scope' => 'local',
            ], 200);
        } catch (Throwable $e) {
            logs()->error("Failed to retrieve layout for path {$path}: " . $e->getMessage());

            return $this->handleError($e, 'Failed to retrieve layout');
        }
    }

    /**
     * @param FluteRequest $fluteRequest The incoming request containing layout data.
     */
    #[Post('save-layout', name: 'pages.saveLayout')]
    public function saveLayout(FluteRequest $fluteRequest): JsonResponse
    {
        $scope = $fluteRequest->input('scope', 'local');

        if ($scope === 'global') {
            $rules = [
                'layout' => 'array',
            ];

            if (!$this->validator->validate($fluteRequest->input(), $rules)) {
                $errors = collect($this->validator->getErrors()->getMessages());
                $firstError = $errors->first()[0] ?? 'Invalid input.';

                return $this->json([
                    'error' => $firstError,
                    'errors' => $errors->toArray(),
                ], 422);
            }

            $layout = $fluteRequest->input('layout', []);

            try {
                $this->pageManager->saveGlobalLayout($layout);
                $this->toast(__('def.layout_saved'), 'success');

                return $this->json([
                    'message' => __('def.layout_saved'),
                    'scope' => 'global',
                ], 200);
            } catch (Throwable $e) {
                logs()->error('Failed to save global layout: ' . $e->getMessage());

                return $this->handleError($e, 'Failed to save global layout');
            }
        }

        $rules = [
            'layout' => 'array',
            'path' => 'required|string',
        ];

        if (!$this->validator->validate($fluteRequest->input(), $rules)) {
            $errors = collect($this->validator->getErrors()->getMessages());
            $firstError = $errors->first()[0] ?? 'Invalid input.';

            return $this->json([
                'error' => $firstError,
                'errors' => $errors->toArray(),
            ], 422);
        }

        $layout = $fluteRequest->input('layout', []);
        $path = $fluteRequest->input('path', '/');

        if (!is_string($path) || $path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        try {
            $this->pageManager->saveLayoutForPath($path, $layout);
            $this->toast(__('def.layout_saved'), 'success');

            return $this->json([
                'message' => __('def.layout_saved'),
                'scope' => 'local',
            ], 200);
        } catch (Throwable $e) {
            logs()->error("Failed to save layout for path {$path}: " . $e->getMessage());

            return $this->handleError($e, 'Failed to save layout');
        }
    }
}
