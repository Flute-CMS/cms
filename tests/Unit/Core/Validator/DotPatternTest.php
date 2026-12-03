<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Core\Validator\DotPattern;
use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;

/**
 * Answers recorded from the removed madesimple/php-arrays: rules written against it must read the same way.
 */
final class DotPatternTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $recorded;

    protected function setUp(): void
    {
        $this->recorded = json_decode(
            (string) file_get_contents(__DIR__ . '/Fixtures/dotted-paths.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function testWildcardPathsReadAsBefore(): void
    {
        $data = $this->recorded['data'];

        foreach ($this->recorded['has'] as $key => $expected) {
            self::assertSame($expected, DotPattern::has($data, (string) $key, '*'), "has {$key}");
        }

        foreach ($this->recorded['collate'] as $key => $expected) {
            self::assertSame($expected, DotPattern::collate($data, (string) $key, '*'), "collate {$key}");
        }

        self::assertFalse(DotPattern::has([], 'a', '*'));
    }

    public function testPlainPathsReadAsBefore(): void
    {
        $data = $this->recorded['data'];

        foreach ($this->recorded['hasPlain'] as $key => $expected) {
            self::assertSame($expected, Arr::has($data, (string) $key), "has {$key}");
        }

        foreach ($this->recorded['get'] as $key => $expected) {
            self::assertSame($expected, Arr::get($data, (string) $key, 'DEF'), "get {$key}");
        }

        foreach ($this->recorded['set'] as $key => [$value, $expected]) {
            $copy = $data;
            Arr::set($copy, (string) $key, $value);
            self::assertSame($expected, $copy, "set {$key}");
        }

        self::assertSame($this->recorded['implode'], Arr::dot($data));
        self::assertSame('DEF', Arr::get('str', 'a', 'DEF'));
    }
}
