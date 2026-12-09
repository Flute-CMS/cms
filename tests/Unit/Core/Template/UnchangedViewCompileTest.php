<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\CompiledViewFilesystem;
use Flute\Core\Template\TemplateCompiler;
use PHPUnit\Framework\TestCase;

final class UnchangedViewCompileTest extends TestCase
{
    public function test_a_view_with_a_newer_date_and_the_same_text_is_compiled_once(): void
    {
        $dir = sys_get_temp_dir() . '/flute-views-' . bin2hex(random_bytes(4));
        mkdir($dir . '/compiled', 0o755, true);
        $view = $dir . '/page.blade.php';
        file_put_contents($view, '<p>{{ $a }}</p>');
        $compiler = new TemplateCompiler(new CompiledViewFilesystem(), $dir . '/compiled');
        $compiler->compile($view);
        $compiled = $compiler->getCompiledPath($view);

        try {
            touch($compiled, time() - 100);
            clearstatcache();
            self::assertTrue($compiler->isExpired($view));

            $compiler->compile($view);

            self::assertFalse($compiler->isExpired($view));
        } finally {
            unlink($compiled);
            unlink($view);
            rmdir($dir . '/compiled');
            rmdir($dir);
        }
    }
}
