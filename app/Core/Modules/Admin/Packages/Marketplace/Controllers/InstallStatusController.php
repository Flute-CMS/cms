<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Controllers;

use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\Services\SessionService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Polled while a module installs. The first poll runs an install that no queue worker will take (ModuleInstallRunner::drive()).
 * Only an install recorded by the sudo-gated Install action can start here.
 */
final class InstallStatusController extends BaseController
{
    public function status(FluteRequest $request): JsonResponse
    {
        $slug = (string) $request->input('slug', '');
        if (preg_match('/^[A-Za-z0-9_.-]{1,128}$/', $slug) !== 1) {
            return new JsonResponse(['state' => '', 'error' => ''], 404);
        }
        app(SessionService::class)->close(); // @mago-expect analysis:mixed-method-access — app() is untyped

        return new JsonResponse(ModuleInstallRunner::drive($slug), 200, ['Cache-Control' => 'no-store']);
    }
}
