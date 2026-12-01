<?php

declare(strict_types = 1);

// The mapper translates labels; a unit run has no translator.
namespace Flute\Admin\UI\Form {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin\UI {
    use Flute\Admin\UI\Form\ActionFields;
    use Flute\Core\Surfaces\Values\Field;
    use PHPUnit\Framework\TestCase;

    final class ActionFieldsTest extends TestCase
    {
        public function test_each_field_becomes_an_admin_control_under_its_own_name(): void
        {
            $mapped = ActionFields::map(
                [
                    new Field('reason', 'Reason', Field::TEXTAREA, required: true),
                    new Field('server', 'Server', Field::SELECT, options: [1 => 'One'], value: 1),
                    new Field('silent', 'Silent', Field::TOGGLE),
                ],
                'form',
                checkboxes: true,
            );

            self::assertSame(
                ['field-textarea', 'field-select', 'field-checkbox'],
                array_map(static fn($c): string => $c->getType(), $mapped),
            );
            self::assertSame(
                ['reason', 'server', 'silent'],
                array_map(static fn($c): string => (string) $c->getProp('name'), $mapped),
            );
            self::assertTrue($mapped[0]->getProp('required'));
        }

        public function test_the_limits_of_a_field_reach_the_control(): void
        {
            [$count, $name, $note] = ActionFields::map([
                new Field('count', 'Count', Field::NUMBER, max: 64, min: 1),
                new Field('name', 'Name', max: 64),
                new Field('note', 'Note'),
            ], 'form');

            self::assertSame([1, 64], [$count->getProp('min'), $count->getProp('max')]);
            self::assertSame([64, 255], [$name->getProp('maxlength'), $note->getProp('maxlength')]);
        }

        public function test_a_short_multi_field_is_a_checklist_and_a_long_one_a_multiple_select(): void
        {
            [$short, $long] = ActionFields::map([
                new Field('servers', 'Servers', Field::MULTI, options: [1 => 'One', 2 => 'Two'], value: [2]),
                new Field('maps', 'Maps', Field::MULTI, options: array_fill(1, Field::CHECKLIST_MAX + 1, 'Map')),
            ], 'form');

            self::assertSame('field-chips', $short->getType());
            self::assertTrue($short->getProp('checklist'));
            self::assertSame([2], $short->getProp('value'));
            self::assertSame('field-select', $long->getType());
            self::assertTrue($long->getProp('multiple'));
        }

        public function test_two_half_fields_under_the_same_conditions_share_a_line(): void
        {
            $mapped = ActionFields::map([
                new Field('min', 'Min', Field::NUMBER, showIf: ['kind' => 'x'], half: true),
                new Field('max', 'Max', Field::NUMBER, showIf: ['kind' => 'x'], half: true),
                new Field('alone', 'Alone', Field::NUMBER, showIf: ['kind' => 'y'], half: true),
                new Field('note', 'Note'),
            ], 'form');

            self::assertSame(
                ['grid', 'when', 'field-input'],
                array_map(static fn($c): string => $c->getType(), $mapped),
            );
            self::assertSame(2, $mapped[0]->getProp('columns'));
            self::assertCount(2, $mapped[0]->getChildren());
        }

        public function test_a_field_asked_on_a_condition_is_wrapped_in_it(): void
        {
            $mapped = ActionFields::map([new Field('note', 'Note', showIf: ['type' => 'ban'])], 'form');

            self::assertSame('when', $mapped[0]->getType());
            self::assertSame(['type', 'ban'], [$mapped[0]->getProp('field'), $mapped[0]->getProp('value')]);
        }
    }
}
