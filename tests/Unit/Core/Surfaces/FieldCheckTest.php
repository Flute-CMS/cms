<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Surfaces;

use Flute\Core\Surfaces\Values\Field;
use Flute\Tests\Support\FluteTestCase;

final class FieldCheckTest extends FluteTestCase
{
    public function test_segment_accepts_only_declared_options(): void
    {
        $fields = [new Field('kind', 'Kind', Field::SEGMENT, required: true, options: [
            'ban' => 'Ban',
            'mute' => 'Mute',
        ])];

        self::assertSame([['kind' => 'mute'], []], Field::check($fields, ['kind' => 'mute']));
        self::assertArrayHasKey('kind', Field::check($fields, ['kind' => 'nuke'])[1]);
        self::assertArrayHasKey('kind', Field::check($fields, [])[1]);
    }

    public function test_duration_is_seconds_within_the_limit_with_or_without_the_script(): void
    {
        $fields = [new Field('term', 'Term', Field::DURATION, required: true, options: [3600 => ''], max: 604800)];

        self::assertSame([['term' => 86400], []], Field::check($fields, ['term' => '86400']));
        self::assertSame([['term' => 7200], []], Field::check($fields, ['term_amount' => '2', 'term_unit' => 'hours']));
        self::assertArrayHasKey('term', Field::check($fields, ['term' => '604801'])[1]);
        self::assertArrayHasKey(
            'term',
            Field::check($fields, ['term_unit' => 'forever'])[1],
            'forever was not offered',
        );
        self::assertArrayHasKey('term', Field::check($fields, [])[1]);

        $open = [new Field('term', 'Term', Field::DURATION, options: [0 => ''])];
        self::assertSame([['term' => 0], []], Field::check($open, ['term_unit' => 'forever']));
        self::assertSame([['term' => null], []], Field::check($open, []));
    }

    public function test_date_is_a_real_calendar_day(): void
    {
        $fields = [new Field('until', 'Until', Field::DATE, required: true)];

        self::assertSame([['until' => '2026-12-31'], []], Field::check($fields, ['until' => '2026-12-31']));
        foreach (['2026-02-30', '31.12.2026', '2026-12-31 10:00', '<b>'] as $bad) {
            self::assertArrayHasKey('until', Field::check($fields, ['until' => $bad])[1], $bad);
        }
    }

    public function test_a_field_that_is_not_asked_is_neither_required_nor_returned(): void
    {
        $fields = [
            new Field('term', 'Term', Field::SEGMENT, required: true, options: [
                'day' => 'Day',
                'date' => 'Until a date',
            ]),
            new Field('until', 'Until', Field::DATE, required: true, showIf: ['term' => 'date']),
            new Field('note', 'Note', required: true, showIf: ['term' => ['day', 'week']]),
        ];

        [$values, $errors] = Field::check($fields, ['term' => 'day', 'until' => 'garbage', 'note' => 'ok']);
        self::assertSame([], $errors);
        self::assertSame(['term' => 'day', 'until' => null, 'note' => 'ok'], $values);

        [$values, $errors] = Field::check($fields, ['term' => 'date', 'note' => 'smuggled']);
        self::assertSame(['until'], array_keys($errors));
        self::assertNull($values['note']);
    }

    public function test_a_multi_field_returns_the_chosen_keys_and_refuses_strangers(): void
    {
        $field = new Field('servers', 'Servers', Field::MULTI, options: [1 => 'One', 2 => 'Two', 3 => 'Three']);

        self::assertSame([['servers' => [1, 3]], []], Field::check([$field], ['servers' => ['3', '1', '']]));
        self::assertSame([], Field::check([$field], [])[0]['servers']);
        self::assertArrayHasKey('servers', Field::check([$field], ['servers' => ['9']])[1]);
        self::assertArrayHasKey('s', Field::check([new Field('s', 'S', Field::MULTI, true, options: [
            1 => 'One',
        ])], [])[1]);
    }

    public function test_a_number_over_the_limit_is_not_called_a_non_number(): void
    {
        $fields = [new Field('count', 'Count', Field::NUMBER, required: true, max: 5)];

        self::assertSame([['count' => 5], []], Field::check($fields, ['count' => '5']));
        $over = Field::check($fields, ['count' => '6'])[1];
        self::assertArrayHasKey('count', $over);
        self::assertNotSame($over['count'], Field::check($fields, ['count' => 'six'])[1]['count']);
    }

    public function test_a_number_under_the_floor_is_refused(): void
    {
        $fields = [new Field('count', 'Count', Field::NUMBER, required: true, max: 5, min: 1)];

        self::assertSame([['count' => 1], []], Field::check($fields, ['count' => '1']));
        self::assertArrayHasKey('count', Field::check($fields, ['count' => '0'])[1]);
        self::assertArrayHasKey('count', Field::check($fields, ['count' => '-1'])[1]);
    }
}
