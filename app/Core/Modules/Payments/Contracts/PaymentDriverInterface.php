<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

interface PaymentDriverInterface
{
    public function getValidationRules(): array;

    public function getName(): string;

    public function getSettingsView(): string;

    public function getAdapter(): string;

    public function validateSettings(array $settings): bool;

    public function getSettings(): array;
}
