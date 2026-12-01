<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Core\Bots\BotFields;
use Flute\Core\Surfaces\Values\Field;
use PHPUnit\Framework\TestCase;

final class BotFieldsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_a_typed_term_reads_in_latin_and_cyrillic_units_and_a_bare_number_is_days(): void
    {
        self::assertSame(30 * 86400, BotFields::seconds('30d'));
        self::assertSame(2 * 604800, BotFields::seconds('2 нед'));
        self::assertSame(12 * 3600, BotFields::seconds('12ч'));
        self::assertSame(3 * 2592000, BotFields::seconds('3mo'));
        self::assertSame(45 * 60, BotFields::seconds('45 min'));
        self::assertSame(7 * 86400, BotFields::seconds('7'));
        self::assertSame(1209600, BotFields::seconds('1209600s'), 'a preset travels as seconds');
        self::assertSame(0, BotFields::seconds('навсегда'));
        self::assertNull(BotFields::seconds('soon'));
        self::assertNull(BotFields::seconds('0d'));
    }

    public function test_multi_and_term_answers_round_trip_through_the_fields_check(): void
    {
        $servers = new Field(
            'server',
            'Servers',
            Field::MULTI,
            true,
            null,
            [1 => 'A', 2 => 'B', 3 => 'C'],
            groups: [
                'EU' => [1, 2],
            ],
        );
        $term = new Field('term', 'Term', Field::DURATION, true, null, [86400 => 'Day', 0 => 'Forever'], 30 * 86400);

        [$values, $errors] = BotFields::check([$servers, $term], ['server' => '#0,3', 'term' => '0']);
        self::assertSame([], $errors);
        self::assertSame([1, 2, 3], $values['server']);
        self::assertSame(0, $values['term']);

        self::assertSame('1,2,3', BotFields::answer($servers, $values['server']));
        self::assertSame('86400s', BotFields::answer($term, 86400));
        self::assertSame(86400, BotFields::check([$term], ['term' => '86400s'])[0]['term']);
    }

    public function test_a_term_past_the_limit_or_unreadable_is_refused(): void
    {
        $term = new Field('term', 'Term', Field::DURATION, false, null, [], 7 * 86400);

        self::assertArrayHasKey('term', BotFields::check([$term], ['term' => '2w'])[1]);
        self::assertArrayHasKey('term', BotFields::check([$term], ['term' => 'later'])[1]);
        self::assertSame([], BotFields::check([$term], ['term' => ''])[1]);
    }
}
