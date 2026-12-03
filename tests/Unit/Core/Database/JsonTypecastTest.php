<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Typecast\JsonTypecast;
use PHPUnit\Framework\TestCase;

/**
 * Degrades corrupt or non-array JSON to [] instead of throwing, unlike Cycle's built-in caster.
 */
final class JsonTypecastTest extends TestCase
{
    private function handler(): JsonTypecast
    {
        // Bare mock: only the datetime rule touches the database.
        $handler = new JsonTypecast('user', $this->createMock(DatabaseInterface::class));
        $handler->setRules(['additional' => 'json']);

        return $handler;
    }

    public function test_non_json_rules_are_delegated_to_the_default_handler(): void
    {
        $handler = new JsonTypecast('user', $this->createMock(DatabaseInterface::class));

        $leftover = $handler->setRules(['additional' => 'json', 'id' => 'int']);
        self::assertSame([], $leftover);

        $out = $handler->cast(['additional' => '{"a":1}', 'id' => '5']);
        self::assertSame(['a' => 1], $out['additional']);
        self::assertSame(5, $out['id']);
    }

    public function test_cast_decodes_valid_json_to_array(): void
    {
        $out = $this->handler()->cast(['additional' => '{"a":1,"b":["x","y"]}']);

        self::assertSame(['a' => 1, 'b' => ['x', 'y']], $out['additional']);
    }

    public function test_cast_degrades_corrupt_json_to_empty_array(): void
    {
        $out = $this->handler()->cast(['additional' => '{not valid json']);

        self::assertSame([], $out['additional'], 'corrupt JSON must not throw — it degrades to []');
    }

    public function test_cast_degrades_scalar_json_to_empty_array(): void
    {
        $out = $this->handler()->cast(['additional' => '42']);

        self::assertSame([], $out['additional']);
    }

    public function test_cast_preserves_sql_null(): void
    {
        $out = $this->handler()->cast(['additional' => null]);

        self::assertNull($out['additional']);
    }

    public function test_cast_passes_through_already_decoded_array(): void
    {
        $out = $this->handler()->cast(['additional' => ['already' => 'array']]);

        self::assertSame(['already' => 'array'], $out['additional']);
    }

    public function test_uncast_encodes_array_to_json_string(): void
    {
        $out = $this->handler()->uncast(['additional' => ['ключ' => 'значение', 'n' => 2]]);

        self::assertIsString($out['additional']);
        // JSON_UNESCAPED_UNICODE keeps Cyrillic readable in storage.
        self::assertSame('{"ключ":"значение","n":2}', $out['additional']);
    }

    public function test_uncast_keeps_the_column_when_a_value_is_not_valid_utf8(): void
    {
        $out = $this->handler()->uncast(['additional' => ['host' => 'db.example', 'last_error' => "bad \xB1 byte"]]);

        self::assertIsString($out['additional']);
        self::assertSame('db.example', json_decode($out['additional'], true)['host']);
    }

    public function test_uncast_preserves_null(): void
    {
        $out = $this->handler()->uncast(['additional' => null]);

        self::assertNull($out['additional']);
    }

    public function test_round_trip_returns_the_original_payload(): void
    {
        $payload = ['nested' => ['a' => 1, 'b' => [true, false, null]], 'unicode' => 'тест'];

        $encoded = $this->handler()->uncast(['additional' => $payload]);
        $decoded = $this->handler()->cast(['additional' => $encoded['additional']]);

        self::assertSame($payload, $decoded['additional']);
    }
}
