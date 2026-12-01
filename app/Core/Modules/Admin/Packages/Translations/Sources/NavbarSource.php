<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Navigation\Support\ClearsNavbarCache;
use Flute\Admin\Packages\Navigation\Surfaces\NavigationFormSurface;
use Flute\Core\Database\Entities\NavbarItem;

final class NavbarSource extends EntityTextSource
{
    use ClearsNavbarCache;

    public function key(): string
    {
        return 'navbar';
    }

    public function label(): string
    {
        return __('admin-translations.sources.navbar');
    }

    public function permission(): string
    {
        return 'admin.navigation';
    }

    protected function entity(): string
    {
        return NavbarItem::class;
    }

    protected function fields(): array
    {
        return [
            'title' => ['admin-translations.fields.title'],
            'description' => ['admin-translations.fields.description', 'text', true],
        ];
    }

    /** @return iterable<ActiveRecord&object{id: int}> */
    protected function records(): iterable
    {
        return NavbarItem::query()->orderBy('position', 'ASC')->fetchAll();
    }

    protected function surface(): ?string
    {
        return NavigationFormSurface::ID;
    }

    protected function url(ActiveRecord $record): string
    {
        return (string) url('/admin/structure');
    }

    protected function ability(): string
    {
        return 'navigation.update';
    }

    protected function persist(ActiveRecord $record, string $field): void
    {
        $record->save();
        $this->clearNavbarCache();
    }
}
