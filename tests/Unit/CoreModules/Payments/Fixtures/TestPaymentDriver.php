<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Fixtures;

use Flute\Core\Modules\Payments\Contracts\PaymentDriverInterface;

final class TestPaymentDriver implements PaymentDriverInterface
{
    public function getValidationRules(): array
    {
        return ['shopId' => 'required|string'];
    }

    public function getName(): string
    {
        return 'Test gateway';
    }

    public function getSettingsView(): string
    {
        return 'payments.test.settings';
    }

    public function getAdapter(): string
    {
        return 'Test_Adapter';
    }

    public function validateSettings(array $settings): bool
    {
        return isset($settings['shopId']) && is_string($settings['shopId']);
    }

    public function getSettings(): array
    {
        return ['shopId' => 'demo'];
    }
}
