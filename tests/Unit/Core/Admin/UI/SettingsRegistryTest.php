<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\Packages\MainSettings\MainSettingsPackage;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

/**
 * Settings registry contract: section order, definition queries used by the save pipeline, and the generated form shape.
 */
final class SettingsRegistryTest extends FluteTestCase
{
    public function test_sections_are_ordered_and_queryable(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('b')->label('b.label')->order(20));
        $registry->addSection(SettingsSection::make('a')->label('a.label')->order(10));

        self::assertSame(['a', 'b'], array_map(static fn($s) => $s->id, $registry->sections()));
        self::assertNotNull($registry->section('a'));
        self::assertNull($registry->section('missing'));
    }

    public function test_a_module_section_with_a_permission_exists_only_for_its_holders(): void
    {
        $provider = new class implements SettingsProviderInterface {
            public function register(SettingsRegistry $registry): void
            {
                $registry->addSection(SettingsSection::make('shop'));
                $registry->add(SettingDefinition::make('shop.open')->section('shop'));
            }
        };
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::ADMIN_SETTINGS, $provider, permission: 'admin.shop.settings');

        $denied = new SettingsRegistry();
        MainSettingsPackage::moduleSections($denied, $surfaces, static fn(string $permission): bool => false);
        self::assertNull($denied->section('shop'), 'the section is shown without its permission');
        self::assertSame([], $denied->definitionsFor('shop'), 'and its settings could be saved');

        $asked = [];
        $allowed = new SettingsRegistry();
        MainSettingsPackage::moduleSections($allowed, $surfaces, static function (string $permission) use (
            &$asked,
        ): bool {
            $asked[] = $permission;

            return true;
        });
        self::assertNotNull($allowed->section('shop'));
        self::assertSame(['admin.shop.settings'], $asked);
    }

    public function test_definition_queries_cover_bracket_inputs(): void
    {
        $registry = new SettingsRegistry();
        $registry->add(
            SettingDefinition::make('app.name')->section('site'),
            SettingDefinition::make('lang.available')->input('available[ru]')->section('site'),
            SettingDefinition::make('auth.check_ip')->section('access'),
        );

        self::assertSame('available', $registry->definitionsFor('site')[1]->inputBaseName());
        self::assertSame([], $registry->definitionsFor('missing'));
    }

    public function test_builder_emits_section_form_with_groups_when_and_advanced_spoiler(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('site')->label('x'));
        $registry->add(
            SettingDefinition::make('app.name')->section('site')->group('g.identity')->label('l.name')->required(),
            SettingDefinition::make('app.oferta_url')
                ->section('site')
                ->group('g.identity')
                ->when('oferta_view')
                ->label('l.oferta'),
            SettingDefinition::make('app.debug')->section('site')->advanced()->control('switch')->label('l.debug'),
        );

        $form = ( new SettingsFormBuilder() )->build($registry, 'site', '/admin/main-settings?_action=saveSection');

        self::assertSame('form', $form->getType());

        $children = $form->getChildren();
        self::assertSame('field-hidden', $children[0]->getType());
        self::assertSame('_section', $children[0]->getProp('name'));
        self::assertSame('site', $children[0]->getProp('value'));

        $identity = $children[1];
        self::assertSame('settings-group', $identity->getType());
        self::assertFalse((bool) $identity->getProp('advanced'));
        $identityChildren = $identity->getChildren();
        self::assertSame('field-input', $identityChildren[0]->getType());
        self::assertSame('when', $identityChildren[1]->getType());
        self::assertSame('oferta_view', $identityChildren[1]->getProp('field'));

        $advanced = $children[2];
        self::assertSame('settings-group', $advanced->getType());
        self::assertTrue((bool) $advanced->getProp('advanced'));
        self::assertSame('field-switch', $advanced->getChildren()[0]->getType());
    }

    public function test_a_stored_secret_is_drawn_with_a_clear_box_and_an_empty_one_without(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('site')->label('x'));
        $registry->add(
            SettingDefinition::make('mymod.token')->section('site')->group('g')->control('password')->value('s3cret'),
            SettingDefinition::make('mymod.key')->section('site')->group('g')->control('password')->value(''),
        );

        $kids = (new SettingsFormBuilder())
            ->build($registry, 'site', '/save')
            ->getChildren()[1]->getChildren();

        self::assertSame('stack', $kids[0]->getType());
        [$field, $clear] = $kids[0]->getChildren();
        self::assertSame('', $field->getProp('value'));
        self::assertSame('field-checkbox', $clear->getType());
        self::assertSame('token__clear', $clear->getProp('name'));
        self::assertSame('field-input', $kids[1]->getType());
    }

    public function test_builder_nests_three_when_levels(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('site')->label('x'));
        $registry->add(
            SettingDefinition::make('app.a')->section('site')->group('g')->control('switch')->label('a'),
            SettingDefinition::make('app.b')
                ->section('site')
                ->group('g')
                ->control('switch')
                ->label('b')
                ->when('a'),
            SettingDefinition::make('app.c')
                ->section('site')
                ->group('g')
                ->control('switch')
                ->label('c')
                ->when('a')
                ->when('b'),
            SettingDefinition::make('app.d')
                ->section('site')
                ->group('g')
                ->label('d')
                ->when('a')
                ->when('b')
                ->when('c'),
        );

        $form = ( new SettingsFormBuilder() )->build($registry, 'site', '/save');
        $group = $form->getChildren()[1];
        self::assertSame('settings-group', $group->getType());

        $kids = $group->getChildren();
        self::assertSame('field-switch', $kids[0]->getType());
        self::assertSame('when', $kids[1]->getType());
        self::assertSame('a', $kids[1]->getProp('field'));
        self::assertSame(0, (int) $kids[1]->getProp('depth'));

        $level1 = $kids[1]->getChildren();
        self::assertSame('field-switch', $level1[0]->getType());
        self::assertSame('when', $level1[1]->getType());
        self::assertSame('b', $level1[1]->getProp('field'));
        self::assertSame(1, (int) $level1[1]->getProp('depth'));

        $level2 = $level1[1]->getChildren();
        self::assertSame('field-switch', $level2[0]->getType());
        self::assertSame('when', $level2[1]->getType());
        self::assertSame('c', $level2[1]->getProp('field'));
        self::assertSame(2, (int) $level2[1]->getProp('depth'));
        self::assertSame('field-input', $level2[1]->getChildren()[0]->getType());
    }
}
