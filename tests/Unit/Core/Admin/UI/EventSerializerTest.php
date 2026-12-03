<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Events\EventSerializer;
use Flute\Tests\Support\FluteTestCase;

final class EventSerializerTest extends FluteTestCase
{
    public function test_single_events_serialize_as_bare_payload(): void
    {
        $result = ActionResult::make()->toast('Saved', 'success')->reload('users.table');

        $trigger = ( new EventSerializer() )->toTriggerArray($result);

        self::assertSame(['message' => 'Saved', 'type' => 'success'], $trigger['flute:toast']);
        self::assertSame(['id' => 'users.table'], $trigger['flute:component.reload']);
    }

    public function test_repeated_events_promote_to_list(): void
    {
        $result = ActionResult::make()->toast('First')->toast('Second');

        $trigger = ( new EventSerializer() )->toTriggerArray($result);

        self::assertCount(2, $trigger['flute:toast']);
        self::assertSame('First', $trigger['flute:toast'][0]['message']);
        self::assertSame('Second', $trigger['flute:toast'][1]['message']);
    }

    public function test_to_headers_includes_trigger_and_navigation(): void
    {
        $result = ActionResult::make()->toast('Bye')->location('/admin/users');

        $headers = ( new EventSerializer() )->toHeaders($result);

        self::assertArrayHasKey('HX-Trigger', $headers);
        self::assertSame('/admin/users', $headers['HX-Location']);
        self::assertStringContainsString('flute:toast', $headers['HX-Trigger']);
    }

    public function test_empty_result_produces_no_headers(): void
    {
        $headers = ( new EventSerializer() )->toHeaders(ActionResult::make());
        self::assertSame([], $headers);
    }

    public function test_trigger_header_is_ascii_safe_and_round_trips_unicode(): void
    {
        $result = ActionResult::make()->toast('Привет/мир');
        $header = ( new EventSerializer() )->toTriggerHeader($result);

        self::assertNotNull($header);
        // HX-Trigger is ISO-8859-1: non-ASCII is \uXXXX-escaped; slashes stay readable.
        self::assertTrue(mb_check_encoding($header, 'ASCII'));
        self::assertStringContainsString('/мир', json_decode($header, true)['flute:toast']['message']);
        // JSON.parse on the client restores the original text.
        self::assertSame('Привет/мир', json_decode($header, true)['flute:toast']['message']);
    }
}
