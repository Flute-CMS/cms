<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use Flute\Core\Modules\Page\Controllers\WidgetController;
use Symfony\Component\HttpFoundation\JsonResponse;

final class TestablePageWidgetController extends WidgetController
{
    public function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    public function toast(string $message, string $type = 'error'): void
    {
    }
}
