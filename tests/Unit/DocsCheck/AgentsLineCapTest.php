<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\DocsCheck;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * The root AGENTS.md stays a routing table: local invariants belong in the nested file that owns them.
 */
final class AgentsLineCapTest extends FluteTestCase
{
    private const ROOT_CAP = 150;

    private const NESTED_CAP = 250;

    public function test_root_agents_file_stays_a_routing_table(): void
    {
        $path = dirname(__DIR__, 3) . '/AGENTS.md';
        $this->assertFileExists($path);

        $this->assertLessThanOrEqual(
            self::ROOT_CAP,
            count(file($path, FILE_IGNORE_NEW_LINES)),
            'Root AGENTS.md must stay ≤'
            . self::ROOT_CAP
            . ' lines — push detail into the nested AGENTS.md that owns it.',
        );
    }

    public function test_nested_agents_files_stay_readable(): void
    {
        $root = dirname(__DIR__, 3);
        // glob() has no recursive `**`, so walk app/Core for nested files at any depth.
        $paths = array_merge(
            glob($root . '/app/AGENTS.md') ?: [],
            glob($root . '/tests/AGENTS.md') ?: [],
            ProjectFiles::under($root . '/app/Core', 'AGENTS.md'),
        );

        $this->assertNotEmpty($paths, 'nested AGENTS.md files are missing');

        foreach ($paths as $path) {
            $this->assertLessThanOrEqual(
                self::NESTED_CAP,
                count(file($path, FILE_IGNORE_NEW_LINES)),
                basename(dirname($path)) . '/AGENTS.md exceeds ' . self::NESTED_CAP . ' lines — split it by subsystem.',
            );
        }
    }
}
