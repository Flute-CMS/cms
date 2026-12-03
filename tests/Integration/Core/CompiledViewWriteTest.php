<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Template\FluteBladeApplication;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CompiledViewWriteTest extends IntegrationTestCase
{
    public function test_a_recompiled_view_never_empties_the_copy_a_reader_already_opened(): void
    {
        $this->bootApp();
        $dir = sys_get_temp_dir() . '/flute-compiled-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $source = $dir . '/view.blade.php';
        $compiler = FluteBladeApplication::getInstance()->get('blade.compiler');
        $compiled = $compiler->getCompiledPath($source);
        $reader = null;

        try {
            file_put_contents($source, 'old view');
            $compiler->compile($source);
            $original = (string) file_get_contents($compiled);
            self::assertStringStartsWith('old view', $original);
            $reader = fopen($compiled, 'rb');
            self::assertIsResource($reader);

            file_put_contents($source, 'new view');
            $compiler->compile($source);

            self::assertSame($original, stream_get_contents($reader), 'the reader keeps a whole file');
            self::assertStringStartsWith('new view', (string) file_get_contents($compiled));
        } finally {
            if (is_resource($reader)) {
                fclose($reader);
            }

            @unlink($compiled);
            @unlink($source);
            rmdir($dir);
        }
    }
}
