<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\SourceMapper;

/**
 * Takes the <source> file map tests/parallel.php built once. Without it every process that sees a deprecation
 * (even an @-suppressed one in vendor) walks and realpath()s the whole app tree, module .git folders included.
 */
final class SharedSourceMap implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $map = getenv('PHPUNIT_SOURCE_MAP');

        if ($map !== false && is_file($map)) {
            SourceMapper::loadFrom($map, $configuration->source());
        }
    }
}
