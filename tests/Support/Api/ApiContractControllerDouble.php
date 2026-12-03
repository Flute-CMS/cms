<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use Flute\Core\Api\Http\Controllers\ApiController;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Exposes the protected respond() so tests can assert the envelope without booting the router.
 */
final class ApiContractControllerDouble extends ApiController
{
    public function run(callable $handler): JsonResponse
    {
        return $this->respond($handler);
    }
}
