<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

final class ModuleEncodedCodeTest extends FluteTestCase
{
    /** A constant array holding an empty key, built or assigned inside code; class constants are only read. */
    private const CONSTANT_WITH_EMPTY_KEY = '~(?<!const )(?:[=(,:]|return|\+)\s*\[(?:[^\[\]()$]*,)?\s*(?:\'\'|"")\s*=>[^\[\]()$]*\]\s*(?:\+|;|\))~';

    /**
     * ionCube Encoder 14.0 corrupts memory when such an array is copied (`['' => 'x'] + $options`), and PHP dies
     * far from the line. `array_fill_keys([''], 'x')` is built at run time and survives.
     */
    public function test_no_constant_array_with_an_empty_key_reaches_the_encoder(): void
    {
        $found = [];
        foreach (ProjectFiles::under(self::projectPath('app/Modules')) as $file) {
            $path = str_replace('\\', '/', $file);
            if (!str_ends_with($path, '.php') || preg_match('~/(Tests|lang|views)/~', $path) === 1) {
                continue;
            }
            $code = (string) preg_replace('~\bconst\s+[A-Z_]+\s*=\s*\[.*?\];~s', '', (string) file_get_contents($path));
            if (preg_match(self::CONSTANT_WITH_EMPTY_KEY, $code, $match) === 1) {
                $found[] = substr($path, strlen(self::projectPath('app/Modules')) + 1) . ': ' . trim($match[0]);
            }
        }

        self::assertSame([], $found);
    }
}
