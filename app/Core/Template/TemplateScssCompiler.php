<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\Logger\QuietLogger;
use ScssPhp\ScssPhp\OutputStyle;

/**
 * The one place that talks to scssphp: a sheet in, CSS out.
 */
class TemplateScssCompiler
{
    /**
     * @param array<int, string> $importPaths
     *
     * @throws \ScssPhp\ScssPhp\Exception\SassException
     */
    public function compile(string $scss, array $importPaths = [], bool $compressed = false): string
    {
        $compiler = new Compiler();
        $compiler->setImportPaths($importPaths);
        $compiler->setOutputStyle($compressed ? OutputStyle::COMPRESSED : OutputStyle::EXPANDED);
        // Sheets are joined into bundles: a byte order mark or `@charset` in the middle becomes part of the next rule.
        $compiler->setCharset(false);
        // Sass deprecates `@import` and division by `/`, which every sheet here uses: unsilenced, each use prints a notice to stderr.
        $compiler->setLogger(new QuietLogger());

        return $compiler->compileString($scss)->getCss();
    }
}
