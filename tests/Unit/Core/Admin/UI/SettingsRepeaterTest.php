<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 4) . '/Support/localization_config_stub.php';
}

namespace Flute\Tests\Unit\Core\Admin\UI {
    use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
    use Flute\Admin\UI\Form\Fields\Repeater;
    use Flute\Admin\UI\Schema\Component;
    use Flute\Admin\UI\Settings\SettingDefinition;
    use Flute\Admin\UI\Settings\SettingsFormBuilder;
    use Flute\Admin\UI\Settings\SettingsPersister;
    use Flute\Admin\UI\Settings\SettingsRegistry;
    use Flute\Admin\UI\Settings\SettingsSection;
    use Flute\Core\Localization\LocaleText;
    use Flute\Tests\Support\FluteTestCase;

    final class SettingsRepeaterTest extends FluteTestCase
    {
        private const PROPS = [
            'maxRows' => 3,
            'columns' => [
                [
                    'key' => 'code',
                    'label' => 'Code',
                    'type' => 'text',
                    'required' => true,
                    'unique' => true,
                    'pattern' => '/^[a-z]+$/',
                ],
                ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'translatable' => true],
                ['key' => 'price', 'label' => 'Price', 'type' => 'number', 'min' => 0, 'max' => 100],
                ['key' => 'kind', 'label' => 'Kind', 'type' => 'select', 'options' => ['a' => 'A', 'b' => 'B']],
                ['key' => 'on', 'label' => 'On', 'type' => 'switch'],
            ],
        ];

        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
        }

        public function test_posted_rows_are_typed_ordered_and_blank_rows_dropped(): void
        {
            $default = LocaleText::defaultLocale();
            [$rows, $why] = Repeater::parse([
                ['_order' => '2', 'code' => ' gold ', 'title' => 'Gold', 'price' => '9.5', 'kind' => 'b', 'on' => '1'],
                ['_order' => '1', 'code' => 'iron', 'title' => [$default => 'Iron', 'xx' => 'Eisen'], 'price' => '3'],
                ['_order' => '3', 'code' => '', 'title' => '', 'price' => ''],
            ], self::PROPS);

            self::assertNull($why);
            self::assertSame(
                [
                    [
                        'code' => 'iron',
                        'title' => [$default => 'Iron', 'xx' => 'Eisen'],
                        'price' => 3,
                        'kind' => 'a',
                        'on' => false,
                    ],
                    ['code' => 'gold', 'title' => 'Gold', 'price' => 9.5, 'kind' => 'b', 'on' => true],
                ],
                $rows,
            );
            self::assertSame([$rows, null], Repeater::parse($rows, self::PROPS), 'its own output reads back unchanged');
            self::assertSame([$rows, null], Repeater::parse((string) json_encode($rows), self::PROPS));
            self::assertSame('Eisen', Repeater::text($rows[0]['title'], 'xx'));
            self::assertSame('Gold', Repeater::text($rows[1]['title'], 'xx'));
        }

        public function test_a_cell_that_breaks_its_column_refuses_the_whole_list(): void
        {
            $broken = [
                'required' => [['title' => 'No code']],
                'pattern' => [['code' => 'Gold!']],
                'unique' => [['code' => 'gold'], ['code' => 'gold']],
                'number' => [['code' => 'a', 'price' => 'cheap']],
                'range' => [['code' => 'a', 'price' => '101']],
                'option' => [['code' => 'a', 'kind' => 'c']],
                'count' => [['code' => 'a'], ['code' => 'b'], ['code' => 'c'], ['code' => 'd']],
                'shape' => 'not json',
            ];
            foreach ($broken as $case => $posted) {
                [$rows, $why] = Repeater::parse($posted, self::PROPS);
                self::assertSame([], $rows, $case);
                self::assertStringStartsWith('validator.rows.' . $case, (string) $why, $case);
            }
        }

        public function test_the_save_refuses_beside_the_field_and_an_emptied_field_stores_no_rows(): void
        {
            $definition = SettingDefinition::make('mymod.items')
                ->section('mymod')
                ->control('repeater')
                ->props(self::PROPS);

            [$posted, $refused] = SaveSectionAction::typedNumbers([$definition], ['items' => [['code' => 'gold']]]);
            self::assertSame([], $refused);
            self::assertSame('gold', $posted['items'][0]['code']);
            self::assertSame($posted['items'], ( new SettingsPersister() )->resolveValue($definition, $posted));

            [, $refused] = SaveSectionAction::typedNumbers([$definition], ['items' => [['code' => 'Gold!']]]);
            self::assertSame(['items'], array_keys($refused));

            // Every row removed posts only the presence marker.
            self::assertSame([], ( new SettingsPersister() )->resolveValue($definition, ['items__present' => '1']));
        }

        public function test_the_form_draws_the_repeater_with_its_columns_and_rows(): void
        {
            $registry = new SettingsRegistry();
            $registry->addSection(SettingsSection::make('mymod')->label('l.section'));
            $registry->add(SettingDefinition::make('mymod.items')
                ->section('mymod')
                ->control('repeater')
                ->props(self::PROPS)
                ->value([['code' => 'gold']]));

            $field = self::find(( new SettingsFormBuilder() )->build($registry, 'mymod', '/save'), 'items');

            self::assertInstanceOf(Repeater::class, $field);
            self::assertSame('field-repeater', $field->fieldType());
            self::assertSame([['code' => 'gold']], $field->getProp('value'));
            self::assertCount(5, $field->getProp('columns'));
        }

        private static function find(Component $component, string $name): ?Component
        {
            if ($component->getProp('name') === $name) {
                return $component;
            }
            foreach ($component->getChildren() as $child) {
                $found = $child instanceof Component ? self::find($child, $name) : null;
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        }
    }
}
