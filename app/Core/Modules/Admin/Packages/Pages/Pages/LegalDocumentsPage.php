<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Pages;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Pages\Handlers\ResetLegalDocumentAction;
use Flute\Admin\Packages\Pages\Handlers\SaveLegalDocumentAction;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Legal\LegalDocuments;

/**
 * Site legal documents, one tab and one form per document, so saving one never posts another's unsaved text.
 */
final class LegalDocumentsPage extends Page
{
    public const URL = '/admin/pages/legal';

    public function title(): ?string
    {
        return 'admin-pages.legal.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.pages.view';
    }

    public static function formId(string $document): string
    {
        return 'legal-form-' . $document;
    }

    /**
     * Field names carry the document key: the four forms share one page and
     * form errors are matched to fields by name across the whole document.
     */
    public static function field(string $name, string $document): string
    {
        return $name . '_' . $document;
    }

    public function schema(PageContext $ctx): Schema
    {
        $documents = app(LegalDocuments::class);

        $tabs = Component::make('tabs', 'legal-tabs');
        foreach (LegalDocuments::DOCUMENTS as $document) {
            $tabs->child(
                Component::make('tab', 'legal-tab-' . $document)
                    ->props(['label' => 'legal.titles.' . $document])
                    ->child($this->form($documents, $document)),
            );
        }

        return Schema::make([
            Component::make('page-header', 'legal-header')->props([
                'title' => 'admin-pages.legal.title',
                'description' => 'admin-pages.legal.description',
                'icon' => 'sl.linear.notebook',
            ]),
            HubTabs::pages(),
            ...( $documents->placeholderValues()['{contact_email}'] === '' ? [self::noEmailAlert($ctx)] : [] ),
            $tabs,
        ]);
    }

    private static function noEmailAlert(PageContext $ctx): Component
    {
        return Component::make('alert', 'legal-no-email')
            ->props([
                'variant' => 'warning',
                'title' => 'admin-pages.legal.no_email_title',
                'text' => 'admin-pages.legal.no_email_text',
            ])
            ->children(
                $ctx->can('admin.system')
                    ? [
                        Component::make('button', 'legal-no-email-set')->props([
                            'label' => 'admin-pages.legal.no_email_action',
                            'variant' => 'secondary',
                            'href' => SettingsPlacement::urlOf('legal') . '~legal_contact_email',
                        ]),
                    ] : [],
            );
    }

    public function form(LegalDocuments $documents, string $document): Form
    {
        $customized = $documents->isCustomized($document);

        return Form::make(self::formId($document))
            ->action((string) url(self::URL . '?_action=saveLegalDocument'))
            ->method('post')
            ->fields([
                Hidden::make('document')->value($document),
                Input::make(self::field('slug', $document), __('admin-pages.legal.slug'))
                    ->help(__('admin-pages.legal.slug_help', [':url' => $documents->url($document)]))
                    ->required()
                    ->value($documents->slug($document)),
                Textarea::make(self::field('content', $document), __('admin-pages.legal.content'))
                    ->help(__($customized ? 'admin-pages.legal.customized' : 'admin-pages.legal.from_template'))
                    ->translatable()
                    ->rows(22)
                    ->richtext('markdown')
                    ->variables(self::variables($documents))
                    ->prop('height', 520)
                    ->value($documents->editorValues($document)),
            ])
            ->rules([
                self::field('slug', $document) => 'required|max:64',
                self::field('content', $document) => 'required',
            ])
            ->child(Component::make('stack', 'legal-actions-' . $document)
                ->props(['direction' => 'horizontal', 'gap' => 'sm'])
                ->children([
                    Component::make('button', 'legal-save-' . $document)->props([
                        'label' => 'admin-pages.legal.save',
                        'type' => 'submit',
                        'variant' => 'primary',
                        'icon' => 'sl.linear.diskette',
                    ]),
                    Component::make('button', 'legal-reset-' . $document)->props([
                        'label' => 'admin-pages.legal.reset',
                        'variant' => 'secondary',
                        'icon' => 'sl.linear.restart',
                        'action' => 'resetLegalDocument',
                        'params' => ['document' => $document],
                        'confirm' => 'admin-pages.legal.reset_confirm',
                        'disabled' => !$customized,
                    ]),
                    Component::make('button', 'legal-open-' . $document)->props([
                        'label' => 'admin-pages.legal.open',
                        'variant' => 'ghost',
                        'icon' => 'sl.linear.square-arrow-right-up',
                        'href' => $documents->url($document),
                        'target' => '_blank',
                    ]),
                ]));
    }

    /**
     * The substitutions, labelled, with the value each one fills in right now.
     *
     * @return list<array{name: string, label: string, description: string, sample: string}>
     */
    public static function variables(LegalDocuments $documents): array
    {
        $out = [];
        foreach ($documents->placeholderValues() as $token => $value) {
            $name = trim($token, '{}');
            $out[] = [
                'name' => $name,
                'label' => __('admin-pages.legal.vars.' . $name),
                'description' => __('admin-pages.legal.vars_help.' . $name),
                'sample' => $value,
            ];
        }

        return $out;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('saveLegalDocument')
                    ->authorize('admin.pages')
                    ->handler(SaveLegalDocumentAction::class),
            )
            ->register(
                ActionDescriptor::make('resetLegalDocument')
                    ->authorize('admin.pages')
                    ->handler(ResetLegalDocumentAction::class),
            );
    }
}
