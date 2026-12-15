<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Translations\Sources\EntityTextSource;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;

/** Announcement texts on the Translations screen. */
final class AnnouncementTexts extends EntityTextSource
{
    public function key(): string
    {
        return 'announcements';
    }

    public function label(): string
    {
        return __('admin-announcements.translations.source');
    }

    public function permission(): string
    {
        return 'admin.announcements';
    }

    protected function entity(): string
    {
        return Announcement::class;
    }

    protected function fields(): array
    {
        return [
            'text' => ['admin-announcements.translations.text'],
            'title' => ['admin-announcements.translations.title', 'text', true],
            'afterText' => ['admin-announcements.translations.after_text', 'text', true],
            'buttonLabel' => ['admin-announcements.translations.button', 'text', true],
            'secondaryButtonLabel' => ['admin-announcements.translations.second_button', 'text', true],
        ];
    }

    /** Visitors never see a draft, so it waits for publishing before it counts as untranslated. */
    protected function records(): iterable
    {
        return Announcement::query()->where('status', 'published')->fetchAll();
    }

    protected function name(ActiveRecord $record): string
    {
        $name = $record instanceof Announcement ? trim(transValue($record->title)) : '';

        return $name !== '' ? $name : parent::name($record);
    }

    protected function url(ActiveRecord $record): string
    {
        return (string) url('/admin/announcements/' . ( $record instanceof Announcement ? $record->id : '' ));
    }

    protected function ability(): string
    {
        return 'announcements.update';
    }

    protected function persist(ActiveRecord $record, string $field): void
    {
        parent::persist($record, $field);
        AnnouncementService::forget();
    }
}
