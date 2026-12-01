<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Core\Console\Command\CompileIconSpritesCommand;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;
use Symfony\Component\Filesystem\Filesystem;

final class CompileIconSpritesCommandTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-icon-sprites-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/sprites', 0o755, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_a_file_left_out_of_the_map_is_not_reported_as_compiled(): void
    {
        file_put_contents($this->base . '/plain.svg', '<svg viewBox="0 0 1 1"></svg>');
        file_put_contents($this->base . '/prolog.svg', '<?xml version="1.0"?><svg viewBox="0 0 1 1"></svg>');

        $compile = new ReflectionMethod(CompileIconSpritesCommand::class, 'compileDirectory');
        $compiled = $compile->invoke(
            new CompileIconSpritesCommand(),
            [$this->base . '/plain.svg', $this->base . '/prolog.svg'],
            $this->base . '/sprites',
            'example',
            false,
        );

        self::assertSame([$this->base . '/plain.svg'], $compiled);
        self::assertSame(['plain'], array_keys(require $this->base . '/sprites/example.php'));
    }
}
