<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Fixtures;

use Flute\Core\Modules\Payments\Contracts\PaymentDriverInterface;

final class AlternatePaymentDriver implements PaymentDriverInterface
{
    public function getValidationRules(): array
    {
        return [];
    }

    public function getName(): string
    {
        return 'Alternate gateway';
    }

    public function getSettingsView(): string
    {
        return '';
    }

    public function getAdapter(): string
    {
        return 'Alternate_Adapter';
    }

    public function validateSettings(array $settings): bool
    {
        return true;
    }

    public function getSettings(): array
    {
        return [];
    }
}
