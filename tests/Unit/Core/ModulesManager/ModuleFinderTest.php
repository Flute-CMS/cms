<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\ModuleFinder;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ModuleFinderTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/flute-module-finder-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/Plain', 0o775, true);
        mkdir($this->root . '/Wrapped/example-1.0', 0o775, true);
        mkdir($this->root . '/Empty', 0o775, true);
        file_put_contents($this->root . '/Plain/module.json', '{}');
        file_put_contents($this->root . '/Wrapped/readme.txt', '');
        file_put_contents($this->root . '/Wrapped/example-1.0/module.json', '{}');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->root);

        parent::tearDown();
    }

    public function test_finds_module_json_at_the_top_and_one_wrapper_deep(): void
    {
        $found = ModuleFinder::getAllJson($this->root);
        ksort($found);

        self::assertSame(
            [
                'Plain' => realpath($this->root . '/Plain/module.json'),
                'Wrapped' => realpath($this->root . '/Wrapped/example-1.0/module.json'),
            ],
            $found,
        );
    }
}
