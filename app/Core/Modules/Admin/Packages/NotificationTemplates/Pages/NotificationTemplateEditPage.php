<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\NotificationTemplates\Forms\NotificationTemplateForm;
use Flute\Admin\Packages\NotificationTemplates\Handlers\ResetTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\UpdateTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Queries\NotificationTemplateListQuery;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\NotificationTemplate;

/** One notification template as a full page: message, channels and buttons, with a live bell preview. */
final class NotificationTemplateEditPage extends Page
{
    public function title(): ?string
    {
        return 'admin-notifications.title.edit';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications.view';
    }

    public static function url(int $id): string
    {
        return (string) url('/admin/notification-templates/' . $id);
    }

    public static function record(PageContext $ctx): ?NotificationTemplate
    {
        $id = (int) $ctx->routeParam('id', 0);

        return $id > 0 ? NotificationTemplate::findByPK($id) : null;
    }

    public function schema(PageContext $ctx): Schema
    {
        $template = self::record($ctx);

        if ($template === null) {
            return Schema::make([
                $this->header('admin-notifications.errors.not_found', null, 'sl.linear.bell-bing'),
                Component::make('empty-state', 'notification-template-missing')->props([
                    'icon' => 'sl.linear.bell-off',
                    'title' => 'admin-notifications.errors.not_found',
                    'description' => 'admin-notifications.errors.not_found_text',
                ]),
            ]);
        }

        $header = $this->header(
            NotificationTemplateForm::display((string) $template->title),
            __('admin-notifications.edit.subtitle', [
                'module' => NotificationTemplateListQuery::sourceLabel($template->module),
                'key' => $template->key,
            ]),
            (string) ( $template->icon ?? '' ) !== '' ? (string) $template->icon : 'sl.linear.bell-bing',
        );

        if ($template->is_customized && $ctx->can('admin.notifications')) {
            $header->child(Component::make('button', 'notification-template-reset')->props([
                'label' => 'admin-notifications.edit.reset',
                'icon' => 'sl.linear.restart',
                'variant' => 'secondary',
                'action' => 'resetTemplate',
                'confirm' => 'admin-notifications.confirms.reset',
            ]));
        }

        $form = NotificationTemplateForm::build($template, self::url((int) $template->id) . '?_action=updateTemplate');

        $panel = view('admin-emails::notification.panel', [
            'title' => NotificationTemplateForm::display((string) $template->title),
            'content' => NotificationTemplateForm::display((string) $template->content),
            'icon' => (string) ( $template->icon ?? '' ),
            'buttons' => NotificationTemplateForm::buttons($template),
            'variables' => NotificationTemplateForm::variables($template),
        ])->render();

        return Schema::make([
            $header,
            Component::make('grid', 'notification-template-editor')
                ->props(['columns' => 2])
                ->children([$form, Component::make('raw', 'notification-template-panel')->props(['html' => $panel])]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        $resolver = static fn(PageContext $c): ?object => self::record($c);

        $registry->register(
            ActionDescriptor::make('updateTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($resolver, 'notificationTemplate.update', 'admin.notifications')
                ->handler(UpdateTemplateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('resetTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($resolver, 'notificationTemplate.reset', 'admin.notifications')
                ->handler(ResetTemplateAction::class),
        );

        return $registry;
    }

    private function header(string $title, ?string $description, string $icon): Component
    {
        return Component::make('page-header', 'notification-template-header')
            ->props(['title' => $title, 'description' => $description, 'icon' => $icon])
            ->child(Component::make('button', 'notification-template-back')->props([
                'label' => 'admin-notifications.edit.back',
                'icon' => 'sl.linear.arrow-left',
                'variant' => 'secondary',
                'href' => (string) url('/admin/notification-templates'),
            ]));
    }
}
