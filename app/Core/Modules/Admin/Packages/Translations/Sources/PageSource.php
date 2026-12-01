<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Core\Database\Entities\Page;

final class PageSource extends EntityTextSource
{
    public function key(): string
    {
        return 'pages';
    }

    public function label(): string
    {
        return __('admin-translations.sources.pages');
    }

    public function permission(): string
    {
        return 'admin.pages';
    }

    protected function entity(): string
    {
        return Page::class;
    }

    protected function fields(): array
    {
        return [
            'title' => ['admin-translations.fields.title'],
            'description' => ['admin-translations.fields.description', 'text', true],
        ];
    }

    protected function surface(): ?string
    {
        return 'pages.form';
    }

    protected function url(ActiveRecord $record): string
    {
        return (string) url('/admin/pages');
    }

    protected function ability(): string
    {
        return 'pages.update';
    }

    /** Through the pages service: it drops the cached page for that route. */
    protected function persist(ActiveRecord $record, string $field): void
    {
        /** @var Page $record */
        /** @var AdminPagesService $pages */
        $pages = app(AdminPagesService::class);
        $pages->savePage($record, [
            'route' => $record->route,
            'title' => $record->title,
            'description' => $record->description,
            'keywords' => $record->keywords,
            'robots' => $record->robots,
            'og_image' => $record->og_image,
        ]);
    }
}
