<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\ORM\Select;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Query\ResourceQuery;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A resource that narrows its entity is narrowed everywhere: the list, its total, a record asked by id. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiResourceConstrainTest extends IntegrationTestCase
{
    public function test_a_constrained_resource_never_shows_what_it_left_out(): void
    {
        $this->bootApp();

        $shown = $this->item('/zz-constrain/shown');
        $left = $this->item('/zz-constrain/left');

        $resource = new class extends AbstractEntityResource {
            public function entity(): string
            {
                return NavbarItem::class;
            }

            public function name(): string
            {
                return 'zz_constrained';
            }

            public function title(): string
            {
                return 'Constrained';
            }

            public function fields(): array
            {
                return [FieldSpec::int('id'), FieldSpec::string('url')];
            }

            protected function constrain(Select $select): Select
            {
                return $select->where('url', '/zz-constrain/shown');
            }
        };

        try {
            $page = ( new ResourceQuery() )->run($resource, []);
            self::assertSame(1, $page['meta']['total']);
            self::assertSame([$shown->id], array_column($page['data'], 'id'));
            self::assertEquals($shown, $resource->findOrFail($shown->id));

            $this->expectException(ApiException::class);
            $resource->findOrFail($left->id);
        } finally {
            $shown->delete();
            $left->delete();
        }
    }

    private function item(string $url): NavbarItem
    {
        $item = new NavbarItem();
        $item->title = 'PHPUnit';
        $item->url = $url;
        $item->position = NavbarItem::nextPosition();
        $item->saveOrFail();

        return $item;
    }
}
