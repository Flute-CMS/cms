<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

final class NotificationSource extends EntityTextSource
{
    public function key(): string
    {
        return 'notifications';
    }

    public function label(): string
    {
        return __('admin-translations.sources.notifications');
    }

    public function permission(): string
    {
        return 'admin.notifications';
    }

    protected function entity(): string
    {
        return NotificationTemplate::class;
    }

    protected function fields(): array
    {
        return [
            'title' => ['admin-translations.fields.title'],
            'content' => ['admin-translations.fields.content'],
        ];
    }

    protected function url(ActiveRecord $record): string
    {
        return (string) url(
            '/admin/notification-templates/' . ( $record instanceof NotificationTemplate ? $record->id : '' ),
        );
    }

    protected function ability(): string
    {
        return 'notificationTemplate.update';
    }

    /** Through the service: marks the template customized and drops its cache. */
    protected function persist(ActiveRecord $record, string $field): void
    {
        /** @var NotificationTemplate $record */
        /** @var NotificationTemplateService $templates */
        $templates = app(NotificationTemplateService::class);
        $templates->update($record, [$field => $record->{$field}]);
    }
}
