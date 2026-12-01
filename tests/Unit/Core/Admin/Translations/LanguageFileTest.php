<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Translations;

use Flute\Admin\Packages\Translations\Support\LanguageFile;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class LanguageFileTest extends FluteTestCase
{
    public function test_what_is_written_reads_back(): void
    {
        $file = LanguageFile::write([
            'def.a' => ['source' => 'One, "two"', 'text' => "Vienas;\n\"du\""],
            'def.list' => ['source' => "Two\n- items", 'text' => "du;=1+1\n- taip"],
            'def.b' => ['source' => '=1', 'text' => '+5 %'],
            'def.c' => ['source' => 'Quote', 'text' => "'taip'"],
        ]);

        self::assertStringContainsString("'+5 %", $file);
        self::assertStringContainsString(";'=1+1", $file);
        self::assertSame(
            ['def.a' => "Vienas;\n\"du\"", 'def.list' => "du;=1+1\n- taip", 'def.b' => '+5 %', 'def.c' => "'taip'"],
            LanguageFile::read($this->file($file)),
        );
    }

    public function test_no_cell_is_a_formula_whatever_the_spreadsheet_splits_by(): void
    {
        foreach (['=1', ' =1', '"=1', 'a;=1', 'a;"=1";b', "a\t =1", "a\n-1", 'a; "+1"'] as $text) {
            $file = LanguageFile::write(['def.a' => ['source' => 'A', 'text' => $text]]);

            self::assertSame(['def.a' => $text], LanguageFile::read($this->file($file)));
            foreach ([',', ';', "\t"] as $separator) {
                $in = fopen($this->file($file), 'r');
                self::assertIsResource($in);
                while (( $row = fgetcsv($in, null, $separator, '"', '') ) !== false) {
                    foreach ($row as $cell) {
                        self::assertDoesNotMatchRegularExpression('/^[\s"]*[=+\-@]/', (string) $cell);
                    }
                }
                fclose($in);
            }
        }
    }

    public function test_a_table_saved_by_a_spreadsheet_with_semicolons_is_read(): void
    {
        self::assertSame(
            ['def.a' => 'Taip'],
            LanguageFile::read($this->file("key;english;translation\r\ndef.a;Yes;Taip\r\n")),
        );
    }

    public function test_another_table_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LanguageFile::read($this->file("a,b\n1,2\n"));
    }

    private function file(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'flute-lang');
        file_put_contents($path, $contents);

        return $path;
    }
}
