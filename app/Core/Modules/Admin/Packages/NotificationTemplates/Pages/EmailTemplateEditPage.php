<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\NotificationTemplates\Handlers\ResetEmailTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\SaveEmailTemplateAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Mail\EmailDocument;
use Flute\Core\Mail\EmailRenderer;

/** One e-mail: subject, preheader and body per language beside a live preview. Locales equal to the code default are not stored, so they follow default changes. */
final class EmailTemplateEditPage extends Page
{
    public const FORM_ID = 'email-template-form';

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
        /** @var EmailRenderer $renderer */
        $renderer = app(EmailRenderer::class);
        $key = (string) $ctx->routeParam('key', '');
        $item = $renderer->catalog()->find($key);

        if ($item === null) {
            return Schema::make([
                $this->header('admin-emails.editor.not_found', []),
                Component::make('alert', 'email-template-not-found')->props([
                    'variant' => 'warning',
                    'title' => 'admin-emails.editor.not_found',
                    'text' => 'admin-emails.editor.not_found_text',
                ]),
            ]);
        }

        $samples = $renderer->catalog()->samples($key);
        $chips = [];
        foreach ($item['variables'] as $name => $description) {
            $chips[] = [
                'name' => (string) $name,
                'label' => __($description),
                'sample' => (string) ( $samples[$name] ?? '' ),
            ];
        }

        // Saving rides the sticky "Unsaved changes" bar, like every text form.
        $form = Form::make(self::FORM_ID)
            ->action((string) url(EmailTemplateListPage::URL . '/' . $key . '?_action=saveEmailTemplate'))
            ->method('post')
            ->fields($this->localeForm($renderer, $key, $chips));

        $actions = [];
        if (count($renderer->locales()) > 1) {
            $actions[] = Component::make('raw', 'email-i18n-bar')->props([
                'html' => view('admin::ui.schema.partials.i18n-bar', ['i18nForm' => self::FORM_ID])->render(),
            ]);
        }
        if ($ctx->can('admin.notifications')) {
            $actions[] = Component::make('raw', 'email-test-send')->props([
                'html' => view('admin-emails::test-send', [
                    'to' => (string) ( user()->getCurrentUser()->email ?? '' ),
                    'debug' => is_debug(),
                ])->render(),
            ]);
        }

        return Schema::make([
            $this->header($item['label'], $actions),
            Component::make('raw', 'email-view-tabs')->props(['html' => view('admin-emails::view-tabs')->render()]),
            Component::make('split', 'email-template-editor')
                ->props(['side' => 'half', 'sticky' => true])
                ->children([
                    $form,
                    Component::make('raw', 'email-editor-panel')->props([
                        'html' => view('admin-emails::editor-panel', [
                            'key' => $key,
                            'locales' => $renderer->locales(),
                        ])->render(),
                    ]),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('saveEmailTemplate')
                ->authorize('admin.notifications')
                ->handler(SaveEmailTemplateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('resetEmailTemplate')
                ->authorize('admin.notifications')
                ->handler(ResetEmailTemplateAction::class),
        );

        return $registry;
    }

    /**
     * @param list<array{name: string, label: string, sample: string}> $chips
     * @return list<Component>
     */
    private function localeForm(EmailRenderer $renderer, string $key, array $chips): array
    {
        $locales = $renderer->locales();
        $html = ['state' => [], 'subject' => [], 'preheader' => [], 'body' => []];
        foreach ($locales as $locale) {
            foreach ($this->localeParts($renderer, $key, $locale, $chips) as $part => $components) {
                $html[$part][$locale] = implode('', array_map(
                    static fn(Component $c): string => AdminUI::renderer()->renderComponent($c),
                    $components,
                ));
            }
        }

        $part = [];
        foreach ($html as $name => $panes) {
            $part[$name] = count($locales) === 1
                ? $panes[$locales[0]]
                : view('admin-emails::locale-panes', [
                    'field' => $name,
                    'default' => $renderer->defaultLocale(),
                    'panes' => $panes,
                ])->render();
        }

        return [
            Component::make('raw', 'email-state')->props(['html' => $part['state']]),
            Component::make('raw', 'email-envelope')->props([
                'html' => '<div class="email-envelope">' . $part['subject'] . $part['preheader'] . '</div>',
            ]),
            Component::make('raw', 'email-body')->props(['html' => $part['body']]),
        ];
    }

    /**
     * @param list<array{name: string, label: string, sample: string}> $chips
     * @return array{state: list<Component>, subject: list<Component>, preheader: list<Component>, body: list<Component>}
     */
    private function localeParts(EmailRenderer $renderer, string $key, string $locale, array $chips): array
    {
        $content = $renderer->content($key, $locale);
        $reset = $content['custom']
            ? AdminUI::renderer()->renderComponent(Component::make('button', 'email-reset-' . $locale)->props([
                'label' => 'admin-emails.editor.reset',
                'variant' => 'ghost',
                'size' => 'small',
                'action' => 'resetEmailTemplate',
                'params' => ['locale' => $locale],
                'confirm' => __('admin-emails.editor.reset_confirm'),
            ]))
            : '';

        $parts = [
            'state' => [
                Component::make('raw', 'email-state-' . $locale)->props([
                    'html' => view('admin-emails::state-line', [
                        'custom' => $content['custom'],
                        'reset' => $reset,
                    ])->render(),
                ]),
            ],
            'subject' => [
                Input::make('subject_' . $locale, __('admin-emails.editor.subject'))
                    ->required()
                    ->variables($chips)
                    ->value($content['subject']),
            ],
            'preheader' => [
                Input::make('preheader_' . $locale, __('admin-emails.editor.preheader'))
                    ->placeholder(__('admin-emails.editor.preheader_help'))
                    ->variables($chips)
                    ->value($content['preheader']),
            ],
        ];

        // Two modes: text inside the site's e-mail layout, or a whole HTML
        // document sent as written. The mode is the body itself (a document or not).
        $html = EmailDocument::isDocument($content['body']);
        $body = Textarea::make('body_' . $locale)
            ->rows(14)
            ->variables($chips)
            ->help($html ? 'admin-emails.editor.body_help_html' : 'admin-emails.editor.body_help')
            ->value($content['body'])
            ->prop('data', ['toolbar' => 'compact', 'ai' => 'false', 'buttons' => 'email']);

        $parts['body'] = [
            Component::make('raw', 'email-mode-' . $locale)->props([
                'html' => view('admin-emails::body-mode', [
                    'locale' => $locale,
                    'mode' => $html ? 'html' : 'text',
                    'default' => $renderer->catalog()->defaults($key, $locale)['body'],
                ])->render(),
            ]),
            $html ? $body->prop('editor', 'code') : $body->richtext(),
        ];

        return $parts;
    }

    /** @param list<Component> $actions */
    private function header(string $title, array $actions): Component
    {
        $header = Component::make('page-header', 'email-template-header')->props(['title' => $title]);
        foreach ($actions as $action) {
            $header->child($action);
        }

        return $header->child(Component::make('button', 'email-template-back')->props([
            'label' => 'admin-emails.editor.back',
            'icon' => 'sl.linear.arrow-left',
            'variant' => 'ghost',
            'href' => (string) url(EmailTemplateListPage::URL),
        ]));
    }
}
