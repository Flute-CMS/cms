<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\TemplateAssets;
    use Flute\Core\Template\TemplateScssCompiler;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\Filesystem\Filesystem;

    final class ScssFailedCompileTest extends FluteTestCase
    {
        public function test_a_sheet_that_does_not_compile_is_compiled_once_per_render(): void
        {
            $tmp = sys_get_temp_dir() . '/flute-scss-fail-' . bin2hex(random_bytes(6));
            $GLOBALS['__flute_template_tmp'] = $tmp;
            mkdir($tmp . '/public/assets/fixtures', 0o775, true);
            $entry = $tmp . '/public/assets/fixtures/broken.scss';
            file_put_contents($entry, ".broken { color: \n");

            $compiler = new class extends TemplateScssCompiler {
                public int $calls = 0;

                public function compile(string $scss, array $importPaths = [], bool $compressed = false): string
                {
                    $this->calls++;

                    return parent::compile($scss, $importPaths, $compressed);
                }
            };

            try {
                $assets = new TemplateAssets($tmp . '/public/');
                ( new \ReflectionProperty(TemplateAssets::class, 'scssCompiler') )->setValue($assets, $compiler);

                $assets->compileSheet($entry);

                self::assertSame(1, $compiler->calls);
                self::assertSame([], glob($tmp . '/public/assets/css/cache/main/*.css') ?: []);
            } finally {
                $GLOBALS['__flute_template_tmp'] = null;
                ( new Filesystem() )->remove($tmp);
            }
        }
    }
}
