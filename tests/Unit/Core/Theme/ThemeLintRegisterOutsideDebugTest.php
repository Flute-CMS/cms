<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Core\Theme\Authoring\ThemeLintMethods;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** A name a core object a helper returns already has: debug refuses it, production skips it and keeps going. */
final class ThemeLintRegisterOutsideDebugTest extends FluteTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_production_skips_the_name_logs_it_once_and_registers_the_rest(): void
    {
        require __DIR__ . '/ThemeLintOutsideDebug.php';
        $GLOBALS['zz_lint_debug'] = false;
        $GLOBALS['zz_lint_logs'] = [];

        ThemeLintMethods::register('exampleBoard', 'isActive');
        ThemeLintMethods::register('isActive');

        self::assertContains('exampleboard', ThemeLintMethods::registered());
        self::assertNotContains('isactive', ThemeLintMethods::registered());
        self::assertCount(1, $GLOBALS['zz_lint_logs']);
        self::assertStringContainsString('->isActive()', $GLOBALS['zz_lint_logs'][0]);
        self::assertNotSame([], ThemeLint::issuesOf('views/x.blade.php', '{{ $board->isActive() }}'));
        self::assertSame([], ThemeLint::issuesOf('views/x.blade.php', '{{ $board->exampleBoard() }}'));

        $this->expectException(\InvalidArgumentException::class);
        ThemeLintMethods::register('delete');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_debug_refuses_the_name(): void
    {
        require __DIR__ . '/ThemeLintOutsideDebug.php';
        $GLOBALS['zz_lint_debug'] = true;

        $this->expectException(\InvalidArgumentException::class);
        ThemeLintMethods::register('exampleBoard', 'isActive');
    }
}
