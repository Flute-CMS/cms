<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Contracts;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

interface ModuleActionInterface
{
    public function action(ModuleInformation &$moduleInformation, ?ModuleManager $moduleManager = null): bool;
}
