<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Integrations;

use Flute\Core\Integrations\ExternalResult;
use GuzzleHttp\Psr7\Response;

/** A service that answers with a bare value (`1`, `ok`) instead of a JSON object, and the cap on any answer's size. */
final class ExternalApiScalarTest extends ExternalApiTestCase
{
    public function test_a_bare_value_is_bad_for_a_json_service_and_data_for_a_scalar_one(): void
    {
        $strict = $this->api([new Response(200, [], '1')]);
        self::assertSame('bad_response', $strict->get('demo', 'vote', [], 60)->reason);

        $api = $this->api([
            new Response(200, [], '1'),
            new Response(200, [], " voted\n"),
            new Response(200, [], '0'),
            new Response(200, [], ''),
        ], ['scalar' => true, 'empty' => static fn(array $data): bool => $data['value'] === 0]);

        self::assertSame(['value' => 1], $api->get('demo', 'vote', ['u' => 'a'], 60)->data);
        self::assertSame(['value' => 'voted'], $api->get('demo', 'vote', ['u' => 'b'], 60)->data);
        self::assertSame(ExternalResult::MISSING, $api->get('demo', 'vote', ['u' => 'c'], 60)->status);
        self::assertSame(ExternalResult::MISSING, $api->get('demo', 'vote', ['u' => 'd'], 60)->status);
        self::assertSame(['value' => 1], $api->get('demo', 'vote', ['u' => 'a'], 60)->data, 'served from the cache');
        self::assertCount(5, $this->requests, 'one of the strict service, four of the scalar one');
    }

    public function test_an_answer_over_the_cap_is_refused_and_not_cached(): void
    {
        $api = $this->api(
            [
                new Response(200, ['Content-Length' => '5000000'], '1'),
                new Response(200, [], str_repeat('7', 65537)),
                new Response(200, [], str_repeat('7', 65536)),
                new Response(200, [], json_encode(['a' => str_repeat('x', 300)])),
            ],
            ['scalar' => true],
            register: static function ($registry): void {
                $registry->register('tight', 'https://tight.example.test', null, ['max_bytes' => 100]);
            },
        );

        self::assertSame('too_large', $api->get('demo', 'big', ['n' => 1], 60)->reason);
        self::assertSame('too_large', $api->get('demo', 'big', ['n' => 2], 60)->reason);
        self::assertTrue($api->get('demo', 'big', ['n' => 2], 60)->ok(), 'the refusal was not remembered');
        self::assertSame('too_large', $api->get('tight', 'big', [], 60)->reason);
    }
}
