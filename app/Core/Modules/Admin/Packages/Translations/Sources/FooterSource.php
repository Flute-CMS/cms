<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Footer\Support\BustsFooterCache;
use Flute\Admin\Packages\Footer\Surfaces\FooterItemFormSurface;
use Flute\Core\Database\Entities\FooterItem;

final class FooterSource extends EntityTextSource
{
    use BustsFooterCache;

    public function key(): string
    {
        return 'footer';
    }

    public function label(): string
    {
        return __('admin-translations.sources.footer');
    }

    public function permission(): string
    {
        return 'admin.footer';
    }

    protected function entity(): string
    {
        return FooterItem::class;
    }

    protected function fields(): array
    {
        return ['title' => ['admin-translations.fields.title']];
    }

    /** @return iterable<ActiveRecord&object{id: int}> */
    protected function records(): iterable
    {
        return FooterItem::query()->orderBy('position', 'ASC')->fetchAll();
    }

    protected function surface(): ?string
    {
        return FooterItemFormSurface::ID;
    }

    protected function url(ActiveRecord $record): string
    {
        return (string) url('/admin/structure/footer');
    }

    protected function ability(): string
    {
        return 'footer.update';
    }

    protected function persist(ActiveRecord $record, string $field): void
    {
        $record->save();
        $this->bustFooterCache();
    }
}
