<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Surface\Modal;
use Flute\Admin\UI\Surface\Popover;
use Flute\Admin\UI\Surface\Sidebar;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class SurfaceTest extends FluteTestCase
{
    public function test_modal_type_and_surface_type(): void
    {
        $modal = Modal::make('m1');

        self::assertSame('modal', $modal->getType());
        self::assertSame('modal', $modal->surfaceType());
        self::assertSame('m1', $modal->getId());
    }

    public function test_sidebar_type_mode_and_defaults(): void
    {
        $sidebar = Sidebar::make('s1');

        self::assertSame('sidebar', $sidebar->getType());
        self::assertSame('sidebar', $sidebar->surfaceType());
        self::assertSame('overlay', $sidebar->getProp('mode'));
        self::assertSame('left', $sidebar->getProp('placement'));

        $sidebar->mode('push');
        self::assertSame('push', $sidebar->toArray()['props']['mode']);
    }

    public function test_popover_type_and_anchor(): void
    {
        $popover = Popover::make('p1')->anchor('#trigger');

        self::assertSame('popover', $popover->getType());
        self::assertSame('popover', $popover->surfaceType());
        self::assertSame('#trigger', $popover->toArray()['props']['anchor']);
    }

    public function test_fluent_setters_land_in_props(): void
    {
        $modal = Modal::make('m2')
            ->title('Edit user')
            ->width('lg')
            ->dirtyGuard(true)
            ->placement('center')
            ->url('/admin/users/1/edit');

        $props = $modal->toArray()['props'];

        self::assertSame('Edit user', $props['title']);
        self::assertSame('lg', $props['width']);
        self::assertTrue($props['dirtyGuard']);
        self::assertSame('center', $props['placement']);
        self::assertSame('/admin/users/1/edit', $props['url']);
    }

    public function test_dirty_message_implies_guard(): void
    {
        $props = Modal::make('d2')->dirtyMessage('You have unsaved changes.')->toArray()['props'];

        self::assertTrue($props['dirtyGuard']);
        self::assertSame('You have unsaved changes.', $props['dirtyMessage']);
    }

    public function test_url_rejects_javascript_scheme(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Modal::make('m3')->url('javascript:alert(1)');
    }

    public function test_children_render_into_tree(): void
    {
        $modal = Modal::make('m4')->child(new SurfaceFakeChild('field-a'))->child(new SurfaceFakeChild('field-b'));

        $array = $modal->toArray();

        self::assertCount(2, $array['children']);
        self::assertSame('surface_fake', $array['children'][0]['type']);
        self::assertSame('field-a', $array['children'][0]['id']);
        self::assertSame('field-b', $array['children'][1]['id']);
    }
}

final class SurfaceFakeChild extends Component
{
    public function __construct(string $id)
    {
        parent::__construct('surface_fake', $id);
    }
}
