<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Scripts;

use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Scripts\SiteScriptLint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteScriptLintTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function clean(): iterable
    {
        yield 'empty' => [''];
        yield 'ready' => ["flute.site.ready(function () {\n  document.body.dataset.x = '1';\n});"];
        yield 'brackets in strings' => ['var a = "(", b = \')]}\', c = "it\'s \\" fine";'];
        yield 'brackets in comments' => ["// ( [ {\n/* ) ] } ` ' */ var a = 1;"];
        yield 'template with expression' => ['var s = `a ${ fn({ b: [1, 2] }) } ) ${`nested ${x}`} end`;'];
        yield 'regex with brackets' => ['var ok = /[)\]}"\'`]+\/(/g.test(s); if (x) { y = s.replace(/"/g, "") }'];
        yield 'regex after keyword' => ['function f(s) { return /\(/.test(s) }'];
        yield 'division' => ["var a = (b / 2) / c; var d = e\n/ f;"];
        yield 'word write' => [
            'el.write("x"); documentWriter.write(1); // document.write(1)' . "\nvar s = 'document.write(';",
        ];
    }

    #[DataProvider('clean')]
    public function test_passes(string $script): void
    {
        self::assertSame([], SiteScriptLint::run($script));
    }

    /** @return iterable<string, array{string, string, string, int}> */
    public static function broken(): iterable
    {
        yield 'open brace' => ["function a() {\n  if (x) {\n}", 'unclosed', '{', 1];
        yield 'extra paren' => ["a();\nb());", 'unexpected', ')', 2];
        yield 'mismatch' => ['a([1, 2)];', 'unexpected', ')', 1];
        yield 'string' => ["var a = 1;\nvar s = 'abc;\nvar b = 2;", 'unclosed', 'string', 2];
        yield 'template' => ['var s = `abc ${x} ;', 'unclosed', 'template', 1];
        yield 'template expression' => ['var s = `abc ${ x ;', 'unclosed', '${', 1];
        yield 'comment' => ["var a;\n/* never", 'unclosed', 'comment', 2];
        yield 'script end tag' => ["var a;\nvar s = '</SCRIPT>';", 'forbidden', '</script', 2];
        yield 'document.write' => ["a();\n\ndocument . write('x');", 'forbidden', 'document.write', 3];
        yield 'document.open' => ['document.open();', 'forbidden', 'document.open', 1];
        yield 'not utf-8' => ["var a = '\xff';", 'encoding', '', 1];
    }

    #[DataProvider('broken')]
    public function test_refuses(string $script, string $code, string $what, int $line): void
    {
        $row = SiteScriptLint::run($script)[0] ?? null;

        self::assertNotNull($row);
        self::assertSame([$code, $what, $line], [$row['code'], $row['what'], $row['line']]);
        self::assertNotSame('', $row['message']);
    }

    public function test_size_cap(): void
    {
        self::assertSame([], SiteScriptLint::run(str_repeat('a', SiteScript::MAX)));
        self::assertSame('too_large', SiteScriptLint::run(str_repeat('a', SiteScript::MAX + 1))[0]['code']);
    }
}
