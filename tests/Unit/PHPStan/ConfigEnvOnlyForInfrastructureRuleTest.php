<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\PHPStan;

use Flute\Tests\PHPStan\Rules\ConfigEnvOnlyForInfrastructureRule;
use PHPStan\Rules\Rule;

/**
 * @extends FluteRuleTestCase<ConfigEnvOnlyForInfrastructureRule>
 */
final class ConfigEnvOnlyForInfrastructureRuleTest extends FluteRuleTestCase
{
    public function test_flags_env_reads_in_product_config(): void
    {
        $msg = 'config/app.php must hold literal values; env is read only for infrastructure keys (cache.php, database.php).';

        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/config/app.php'], [
            [$msg, 4],
            [$msg, 5],
            [$msg, 6],
        ]);
    }

    public function test_ignores_files_outside_the_config_dir(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/route-file.php'], []);
    }

    public function test_allows_infrastructure_config(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/config/cache.php'], []);
    }

    protected function getRule(): Rule
    {
        return new ConfigEnvOnlyForInfrastructureRule(__DIR__ . '/../../PHPStan/Fixtures/config');
    }
}
