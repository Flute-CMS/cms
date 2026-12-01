<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\EmailTemplate;
use Flute\Core\Mail\EmailRenderer;
use Flute\Core\Services\EmailService;
use Throwable;

/** Every e-mail the site sends, grouped system / notifications; a row opens the editor. */
final class EmailTemplateListPage extends Page
{
    public const URL = '/admin/email-templates';

    public function title(): ?string
    {
        return 'admin-emails.list.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $renderer = app(EmailRenderer::class);
        $locales = $renderer->locales();
        $edited = $this->editedLocales();

        $groups = [];
        foreach ($renderer->catalog()->all() as $key => $item) {
            $groups[$item['group']][] = [
                'label' => $item['label'],
                'key' => $key,
                'href' => (string) url(self::URL . '/' . $key),
                'locales' => array_map(static fn(string $l): array => [
                    'code' => $l,
                    'custom' => in_array($l, $edited[$key] ?? [], true),
                ], $locales),
            ];
        }

        $components = [
            Component::make('page-header', 'email-templates-header')
                ->props([
                    'title' => 'admin-emails.list.title',
                    'description' => 'admin-emails.list.description',
                    'icon' => 'sl.linear.letter',
                ])
                ->child(Component::make('button', 'email-layout-open')->props([
                    'label' => 'admin-emails.list.layout_action',
                    'icon' => 'sl.linear.palette',
                    'variant' => 'secondary',
                    'href' => (string) url(EmailLayoutPage::URL),
                ])),
            HubTabs::notifications(),
        ];

        if (!EmailService::isConfigured()) {
            $components[] = Component::make('alert', 'email-templates-mail-off')
                ->props(['variant' => 'warning', 'text' => 'admin-emails.list.mail_off'])
                ->child(Component::make('button', 'email-templates-mail-settings')->props([
                    'label' => 'admin-notifications.alerts.mail_settings',
                    'icon' => 'sl.linear.letter',
                    'variant' => 'secondary',
                    'href' => '/admin/main-settings#mailing~smtp',
                ]));
        }

        $components[] = Component::make('raw', 'email-templates-list')->props([
            'html' => view('admin-emails::list', ['groups' => $groups])->render(),
        ]);

        return Schema::make($components);
    }

    /** @return array<string, list<string>> template key => locales with an override */
    private function editedLocales(): array
    {
        $map = [];

        try {
            foreach (EmailTemplate::findAll() as $row) {
                $map[$row->templateKey][] = $row->locale;
            }
        } catch (Throwable) {
            return [];
        }

        return $map;
    }
}
