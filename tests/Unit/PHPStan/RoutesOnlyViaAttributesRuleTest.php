<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\PHPStan;

use Flute\Tests\PHPStan\Rules\RoutesOnlyViaAttributesRule;
use PHPStan\Rules\Rule;

/**
 * @extends FluteRuleTestCase<RoutesOnlyViaAttributesRule>
 */
final class RoutesOnlyViaAttributesRuleTest extends FluteRuleTestCase
{
    private const MESSAGE = 'Routes are declared with #[Route] only; a file-level router call is allowed only in an admin routes.php.';

    public function test_flags_file_level_router_calls_outside_routes_php(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/route-file.php'], [
            [self::MESSAGE, 7],
            [self::MESSAGE, 10],
            [self::MESSAGE, 11],
            [self::MESSAGE, 12],
            [self::MESSAGE, 14],
        ]);
    }

    public function test_allows_admin_routes_php(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/routes.php'], []);
    }

    protected function getRule(): Rule
    {
        return new RoutesOnlyViaAttributesRule();
    }
}
