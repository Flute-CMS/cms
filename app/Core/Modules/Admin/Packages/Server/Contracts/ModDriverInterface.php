<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Contracts;

interface ModDriverInterface
{
    public function getName(): string;

    public function getSettingsView(): string;

    public function getValidationRules(): array;
}
