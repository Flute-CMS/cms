<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Tips\Fixtures;

use Flute\Core\Modules\Tips\Controllers\TipController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class TestableTipController extends TipController
{
    public array $tips = [
        'known_tip' => [
            'permission' => 'admin.tips',
            'completed' => false,
        ],
        'completed_tip' => [
            'permission' => 'admin.tips',
            'completed' => true,
        ],
    ];

    public array $allowedPermissions = [];

    public array $canCalls = [];

    public array $configWrites = [];

    public function error(string|array $message, int|string $status = 403): Response
    {
        return new JsonResponse(['error' => $message], (int) $status);
    }

    public function success($message = null, int $status = 200): JsonResponse
    {
        return new JsonResponse(['success' => $message], $status);
    }

    protected function tipConfig(string $tip): mixed
    {
        return $this->tips[$tip] ?? null;
    }

    protected function tipsConfig(): array
    {
        return $this->tips;
    }

    protected function userCan(string $permission): bool
    {
        $this->canCalls[] = $permission;

        return in_array($permission, $this->allowedPermissions, true);
    }

    protected function writeTipsConfig(array $tips): void
    {
        $this->configWrites[] = $tips;
    }
}
