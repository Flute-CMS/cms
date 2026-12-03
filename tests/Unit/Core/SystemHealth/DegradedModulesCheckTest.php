<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\SystemHealth;

use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Core\SystemHealth\Checks\DegradedModulesCheck;
use Flute\Core\SystemHealth\HealthResult;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DegradedModulesCheckTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_nothing_degraded_is_ok(): void
    {
        self::assertSame(HealthResult::OK, ( new DegradedModulesCheck() )->check()->status);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_licence_code_of_a_failed_module_becomes_the_reason(): void
    {
        ModuleRegister::markDegraded('Alpha', new RuntimeException('Undefined index: x'));
        ModuleRegister::markDegraded(
            'Beta',
            new RuntimeException(
                'FLUTE_LICENSE_ERROR domain_mismatch: The configured site domain is outside the licensed domain.',
            ),
        );

        $result = ( new DegradedModulesCheck() )->check();

        self::assertSame(HealthResult::WARN, $result->status);
        self::assertSame('license_domain', $result->details['reason']);
        self::assertSame('Alpha, Beta', $result->details['modules']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_failure_without_a_licence_code_points_to_the_error_log(): void
    {
        ModuleRegister::markDegraded('Alpha', new RuntimeException('Class not found'));

        self::assertSame('failed', ( new DegradedModulesCheck() )->check()->details['reason']);
    }
}
