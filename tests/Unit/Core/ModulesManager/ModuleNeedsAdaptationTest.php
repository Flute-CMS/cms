<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ModuleNeedsAdaptationTest extends FluteTestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function manifests(): iterable
    {
        yield 'no dependencies' => ['{"name":"Demo"}', true];
        yield 'no flute constraint' => ['{"name":"Demo","dependencies":{"php":">=8.2"}}', true];
        yield 'empty' => ['{"name":"Demo","dependencies":{"flute":""}}', true];
        yield 'garbage' => ['{"name":"Demo","dependencies":{"flute":"latest please"}}', true];
        yield 'not a string' => ['{"name":"Demo","dependencies":{"flute":{"min":"2.0"}}}', true];
        yield 'any 1.0 or newer' => ['{"name":"Demo","dependencies":{"flute":">=1.0.0"}}', true];
        yield 'anything' => ['{"name":"Demo","dependencies":{"flute":"*"}}', true];
        yield 'caret 1.5' => ['{"name":"Demo","dependencies":{"flute":"^1.5"}}', true];
        yield 'bare 1.0 reads as a minimum' => ['{"name":"Demo","dependencies":{"flute":"1.0"}}', true];
        yield 'caret 2.0' => ['{"name":"Demo","dependencies":{"flute":"^2.0"}}', false];
        yield '2.0 or newer' => ['{"name":"Demo","dependencies":{"flute":">=2.0"}}', false];
        yield 'escaped 2.0 or newer' => ['{"name":"Demo","dependencies":{"flute":"&gt;=2.0"}}', false];
        yield 'tilde 2.1, a newer engine' => ['{"name":"Demo","dependencies":{"flute":"~2.1"}}', false];
        yield 'caret 3.0, a newer engine' => ['{"name":"Demo","dependencies":{"flute":"^3.0"}}', false];
    }

    #[DataProvider('manifests')]
    public function test_a_module_needs_adaptation_when_its_flute_constraint_allows_1_x_or_says_nothing(
        string $manifest,
        bool $needsAdaptation,
    ): void {
        self::assertSame($needsAdaptation, ( new ModuleInformation($manifest, 'demo') )->needsAdaptation());
    }
}
