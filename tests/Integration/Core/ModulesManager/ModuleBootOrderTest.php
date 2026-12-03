<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\ModulesManager;

use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Tests\Integration\Core\ModulesManager\Fixtures\EarlyConsumerProvider;
use Flute\Tests\Integration\Core\ModulesManager\Fixtures\LateBinderProvider;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A module that boots first still gets what a later module binds in register(). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleBootOrderTest extends IntegrationTestCase
{
    public function test_every_module_registers_before_any_boots(): void
    {
        $this->bootApp('/');

        ModuleRegister::registerServiceProviders([
            ['active' => true, 'class' => EarlyConsumerProvider::class, 'module' => 'EarlyConsumer'],
            ['active' => true, 'class' => LateBinderProvider::class, 'module' => 'LateBinder'],
        ]);

        self::assertSame('bound by the later module', EarlyConsumerProvider::$seen);
    }
}
