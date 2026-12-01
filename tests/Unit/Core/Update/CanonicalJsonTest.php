<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Package\CanonicalJson;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class CanonicalJsonTest extends FluteTestCase
{
    public function test_keys_sorted_at_every_depth_lists_kept(): void
    {
        $tree = json_decode('{"b":1,"a":{"d":[3,1],"c":"é/x"}}');

        self::assertSame('{"a":{"c":"é/x","d":[3,1]},"b":1}', CanonicalJson::encode($tree));
    }

    public function test_keys_sort_by_bytes_not_by_locale_or_number(): void
    {
        $tree = json_decode('{"b":1,"B":2,"10":3,"9":4,"а":5}');

        self::assertSame('{"10":3,"9":4,"B":2,"b":1,"а":5}', CanonicalJson::encode($tree));
    }

    public function test_an_empty_object_stays_an_object_and_an_empty_list_a_list(): void
    {
        self::assertSame('{"l":[],"m":{}}', CanonicalJson::encode(json_decode('{"m":{},"l":[]}')));
    }

    public function test_an_associative_array_is_an_object(): void
    {
        self::assertSame('{"a":[1,2],"b":{"x":true}}', CanonicalJson::encode(['b' => ['x' => true], 'a' => [1, 2]]));
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'fraction' => ['{"a":1.5}'];
        yield 'control character in a value' => ['{"a":"x\u0001"}'];
        yield 'control character in a key' => ['{"a\u001f":1}'];
        yield 'delete character' => ['{"a":"\u007f"}'];
    }

    #[DataProvider('refused')]
    public function test_a_tree_the_contract_forbids_is_refused(string $json): void
    {
        $this->expectException(InvalidArgumentException::class);

        CanonicalJson::encode(json_decode($json));
    }
}
