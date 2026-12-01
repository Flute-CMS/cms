<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Tips;

use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Tips\Fixtures\TestableTipController;
use Symfony\Component\HttpFoundation\JsonResponse;

final class TipControllerTest extends FluteTestCase
{
    public function test_missing_tip_key_is_rejected_without_permission_check_or_config_write(): void
    {
        $controller = new TestableTipController();

        $response = $controller->complete(FluteRequest::create('/api/tip/complete', 'POST'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'Tip key is required or is already complete'], $this->decodeJson($response));
        self::assertSame([], $controller->canCalls);
        self::assertSame([], $controller->configWrites);
    }

    public function test_unknown_tip_key_is_rejected_without_permission_check_or_config_write(): void
    {
        $controller = new TestableTipController();

        $response = $controller->complete(FluteRequest::create('/api/tip/complete', 'POST', [
            'tip' => 'unknown_tip',
        ]));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'Tip key is required or is already complete'], $this->decodeJson($response));
        self::assertSame([], $controller->canCalls);
        self::assertSame([], $controller->configWrites);
    }

    public function test_a_key_that_is_not_one_flat_name_is_rejected_without_config_write(): void
    {
        $controller = new TestableTipController();
        $controller->tips['known_tip.completed'] = ['permission' => 'admin.tips', 'completed' => false];
        $controller->allowedPermissions = ['admin.tips'];

        $response = $controller->complete(FluteRequest::create('/api/tip/complete', 'POST', [
            'tip' => 'known_tip.completed',
        ]));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], $controller->configWrites);
    }

    public function test_already_completed_tip_is_rejected_without_config_write(): void
    {
        $controller = new TestableTipController();

        $response = $controller->complete(FluteRequest::create('/api/tip/complete', 'POST', [
            'tip' => 'completed_tip',
        ]));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'Tip key is required or is already complete'], $this->decodeJson($response));
        self::assertSame([], $controller->canCalls);
        self::assertSame([], $controller->configWrites);
    }

    public function test_permission_denied_tip_is_rejected_without_config_write(): void
    {
        $controller = new TestableTipController();

        $response = $controller->complete(FluteRequest::create('/api/tip/complete', 'POST', [
            'tip' => 'known_tip',
        ]));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'You do not have permission to complete this tip'], $this->decodeJson($response));
        self::assertSame(['admin.tips'], $controller->canCalls);
        self::assertSame([], $controller->configWrites);
    }

    private function decodeJson(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true);

        self::assertIsArray($payload);

        return $payload;
    }
}
