<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\PHPStan;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * PHPStan's test container needs more than the CLI default 128M when the unit suite shares the process.
 *
 * @template TRule of Rule
 * @extends RuleTestCase<TRule>
 */
abstract class FluteRuleTestCase extends RuleTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (ini_get('memory_limit') !== '-1') {
            ini_set('memory_limit', '1G');
        }
    }
}
