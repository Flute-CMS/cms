<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Contracts;

interface ModuleExtensionInterface
{
    /**
     * Registers extra functionality or services; called by the module provider during its register phase.
     */
    public function register(): void;
}
