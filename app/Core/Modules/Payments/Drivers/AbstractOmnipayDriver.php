<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Drivers;

use Flute\Core\Modules\Payments\Contracts\PaymentDriverInterface;

abstract class AbstractOmnipayDriver implements PaymentDriverInterface
{
    public ?string $adapter = null;

    public ?string $name = null;

    public ?string $settingsView = null;

    /**
     * Validation rules. (when creating/editing a payment gateway)
     */
    public function getValidationRules(): array
    {
        return [];
    }

    public function getName(): string
    {
        return $this->name ?? '';
    }

    public function getSettingsView(): string
    {
        return $this->settingsView ?? '';
    }

    public function getAdapter(): string
    {
        return $this->adapter ?? '';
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
