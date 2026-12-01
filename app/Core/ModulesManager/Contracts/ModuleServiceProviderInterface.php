<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Contracts;

interface ModuleServiceProviderInterface
{
    public function boot(\DI\Container $container): void;

    public function register(\DI\Container $container): void;

    public function getEventListeners(): array;

    public function isExtensionsCallable(): bool;

    public function setModuleName(string $moduleName): void;

    public function getModuleName(): string;
}
