<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Actions\ModuleUninstall;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ModuleUninstallSafetyTest extends FluteTestCase
{
    public function test_uninstall_rejects_path_like_module_key_before_touching_runtime(): void
    {
        $module = new ModuleInformation('{"name":"Bad"}', '../Bad');
        $action = new ModuleUninstall();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid module key '../Bad'");

        $action->action($module, null);
    }
}
