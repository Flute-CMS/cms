<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Flute\Core\Modules\Payments\Contracts\PaymentDriverInterface;

final class BlankAdapterDriver implements PaymentDriverInterface
{
    public function getValidationRules(): array
    {
        return [];
    }

    public function getName(): string
    {
        return 'Blank';
    }

    public function getSettingsView(): string
    {
        return '';
    }

    public function getAdapter(): string
    {
        return '';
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
