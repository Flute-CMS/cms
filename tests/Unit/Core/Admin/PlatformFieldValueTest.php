<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Fields\Select;
use Flute\Admin\Platform\Layouts\View;
use Flute\Admin\Platform\Repository;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Support\Collection;

final class PlatformFieldValueTest extends FluteTestCase
{
    public function test_select_maps_a_collection_of_entities_to_their_value_field(): void
    {
        $select = self::select();
        $select->set('value', new Collection([(object) ['id' => 3], (object) ['id' => 7]]));

        ( fn() => $this->formatValue() )->call($select);

        self::assertSame([3, 7], $select->get('value'));
    }

    public function test_select_maps_a_single_entity_to_its_value_field(): void
    {
        $select = self::select();
        $select->set('value', (object) ['id' => 5]);

        ( fn() => $this->formatValue() )->call($select);

        self::assertSame(5, $select->get('value'));
    }

    public function test_view_layout_accepts_arrayable_data_and_repository_reads_its_items(): void
    {
        $view = new class('admin::x', new Collection(['a' => 1])) extends View {
            /** @return array<array-key, mixed> */
            public function data(): array
            {
                return ( new \ReflectionProperty(View::class, 'data') )->getValue($this);
            }
        };

        self::assertSame(['a' => 1], $view->data());
        self::assertSame(1, ( new Repository(['a' => 1]) )->get('a'));
    }

    private static function select(): Select
    {
        return new Select();
    }
}
