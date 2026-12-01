<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Footer\Support\BustsFooterCache;
use Flute\Admin\Packages\Footer\Surfaces\FooterSocialFormSurface;
use Flute\Core\Database\Entities\FooterSocial;

final class FooterSocialSource extends EntityTextSource
{
    use BustsFooterCache;

    public function key(): string
    {
        return 'socials';
    }

    public function label(): string
    {
        return __('admin-translations.sources.socials');
    }

    public function permission(): string
    {
        return 'admin.footer';
    }

    protected function entity(): string
    {
        return FooterSocial::class;
    }

    protected function fields(): array
    {
        return ['name' => ['admin-translations.fields.name']];
    }

    protected function surface(): ?string
    {
        return FooterSocialFormSurface::ID;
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
