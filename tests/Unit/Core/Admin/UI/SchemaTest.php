<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Tests\Support\FluteTestCase;

final class SchemaTest extends FluteTestCase
{
    public function test_component_builds_nested_tree(): void
    {
        $component = Component::make('section', 'header')
            ->prop('title', 'Users')
            ->child(Component::make('button')->prop('label', 'Create'));

        $array = $component->toArray();

        self::assertSame('section', $array['type']);
        self::assertSame('header', $array['id']);
        self::assertSame('Users', $array['props']['title']);
        self::assertCount(1, $array['children']);
        self::assertSame('button', $array['children'][0]['type']);
        self::assertSame('Create', $array['children'][0]['props']['label']);
    }

    public function test_schema_collects_components(): void
    {
        $schema = Schema::make([
            Component::make('a'),
            Component::make('b'),
        ])->add(Component::make('c'));

        self::assertCount(3, $schema->components());
        self::assertFalse($schema->isEmpty());
        self::assertSame(['a', 'b', 'c'], array_column($schema->toArray(), 'type'));
    }

    public function test_move_to_front_lifts_the_first_component_of_a_type(): void
    {
        $schema = Schema::make([
            Component::make('page-header'),
            Component::make('page-tabs', 'hub'),
            Component::make('table'),
            Component::make('page-tabs', 'second'),
        ])->moveToFront('page-tabs');

        self::assertSame(['page-tabs', 'page-header', 'table', 'page-tabs'], array_column($schema->toArray(), 'type'));
        self::assertSame('hub', $schema->components()[0]->getId());
        self::assertSame(
            ['a'],
            array_column(Schema::make([Component::make('a')])->moveToFront('page-tabs')->toArray(), 'type'),
        );
    }

    public function test_page_context_route_param_separate_from_input(): void
    {
        $ctx = PageContext::permissive(['id' => 999], ['id' => 5]);

        // Trusted identity from route, not the spoofable body.
        self::assertSame(5, $ctx->routeParam('id'));
        self::assertSame(999, $ctx->input('id'));
        self::assertSame(['id' => 999], $ctx->only(['id']));
        self::assertTrue($ctx->has('id'));
    }

    public function test_page_context_can_delegates_to_authorizer(): void
    {
        $ctx = new PageContext([], [], static fn(array $perms) => $perms === ['admin.x']);

        self::assertTrue($ctx->can('admin.x'));
        self::assertFalse($ctx->can('admin.y'));
    }
}
