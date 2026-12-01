<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit;

use Flute\Tests\Support\FluteTestCase;

final class ComposerScriptsTest extends FluteTestCase
{
    public function test_default_test_script_runs_quality_and_phpunit_gates(): void
    {
        $composer = json_decode(
            (string) file_get_contents(self::projectPath('composer.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        self::assertSame(
            ['@test:qa', '@test:unit', '@test:integration', '@test:screens'],
            $composer['scripts']['test'] ?? null,
        );
        self::assertArrayHasKey('test:phpunit', $composer['scripts']);
        self::assertArrayHasKey('test:integration', $composer['scripts']);
        self::assertArrayHasKey('test:screens', $composer['scripts']);
    }
}
