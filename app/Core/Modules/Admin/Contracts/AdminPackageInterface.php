<?php

declare(strict_types = 1);

namespace Flute\Admin\Contracts;

interface AdminPackageInterface
{
    public function initialize(): void;

    public function getPermissions(): array;

    public function getMenuItems(): array;

    /**
     * This method is called after all packages have been initialized and allows the package to perform actions that depend on other services.
     */
    public function boot(): void;

    public function getPriority(): int;

    public function getBasePath(): string;
}
