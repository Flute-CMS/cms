<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Pages;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\Pages\Pages\PageListPage;
use Flute\Admin\Packages\Structure\Handlers\SaveStructureAction;
use Flute\Admin\Packages\Structure\Support\StructureEditor;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Throwable;

/**
 * Menu and footer tabs; every edit stays in the browser until the page save bar posts the zone form.
 */
final class StructurePage extends Page
{
    public const URL = '/admin/structure';

    public const ZONE_NAV = 'nav';
    public const ZONE_FOOT = 'foot';

    public static function isZone(string $zone): bool
    {
        return $zone === self::ZONE_NAV || $zone === self::ZONE_FOOT;
    }

    /** Permission required to write a zone — the one its own package uses. */
    public static function zonePermission(string $zone): string
    {
        return $zone === self::ZONE_NAV ? 'admin.navigation' : 'admin.footer';
    }

    public function title(): ?string
    {
        return 'admin-structure.title';
    }

    public function permission(): string|array|null
    {
        return 'admin';
    }

    public function schema(PageContext $ctx): Schema
    {
        $zone = str_ends_with(rtrim((string) request()->getPathInfo(), '/'), '/structure')
            ? self::ZONE_NAV
            : self::ZONE_FOOT;

        $schema = [
            Component::make('page-header', 'structure-header')->props([
                'title' => 'admin-structure.title',
                'description' => 'admin-structure.description',
                'docs' => 'site/menu-footer',
            ]),
            HubTabs::siteStructure($ctx),
        ];

        if (!$ctx->can($zone === self::ZONE_NAV ? 'admin.navigation.view' : 'admin.footer.view')) {
            $schema[] = Component::make('empty-state', 'structure-denied')->props([
                'title' => __('def.access_denied'),
            ]);

            return Schema::make($schema);
        }

        $editor = new StructureEditor();
        $texts = $zone === self::ZONE_FOOT ? $this->footerTexts($ctx) : null;

        $schema[] = Component::make('structure-preview', 'structure-preview')->props([
            'zone' => $zone,
            'brand' => $this->brand(),
            'forms' => array_values(array_filter([StructureEditor::formId($zone), $texts?->getId()])),
        ]);

        $draftLink = $zone === self::ZONE_NAV ? $this->draftLinkAlert($ctx) : null;
        if ($draftLink !== null) {
            $schema[] = $draftLink;
        }

        $schema[] = $editor->form($zone);

        if ($texts !== null) {
            $schema[] = Component::make('section', 'structure-texts')
                ->props(['title' => 'admin-structure.texts.title'])
                ->child($texts);
        } elseif ($zone === self::ZONE_FOOT) {
            $schema[] = Component::make('raw', 'structure-texts-link')->props([
                'text' => __('admin-structure.texts.no_access'),
            ]);
        }

        return Schema::make($schema);
    }

    /**
     * The footer copyright / description / extra text are settings (Settings →
     * Footer); they post to the settings save, so the permission and audit there apply.
     */
    private function footerTexts(PageContext $ctx): ?Component
    {
        if (!$ctx->can('admin.system')) {
            return null;
        }

        try {
            $registry = app(SettingsRegistry::class);

            if (!$registry instanceof SettingsRegistry || $registry->section('footer') === null) {
                return null;
            }

            return ( new SettingsFormBuilder() )->build(
                $registry,
                'footer',
                (string) url(SettingsPage::URL . '?_action=saveSection'),
            );
        } catch (Throwable) {
            return null;
        }
    }

    /** A menu item leading to a page that is not live: visitors who follow it get a 404. */
    private function draftLinkAlert(PageContext $ctx): ?Component
    {
        $drafts = [];
        foreach (SectionPage::query()->where('published', '=', null)->fetchAll() as $page) {
            $slug = $page instanceof SectionPage ? $page->slug ?? $page->draft['meta']['slug'] ?? null : null;
            if (
                is_string($slug)
                && $slug !== ''
                && $slug !== ReservedSlugRegistry::HOME
                && app(SlugMap::class)->resolve($slug) === null
            ) {
                $drafts['/' . $slug] = true;
            }
        }
        if ($drafts === []) {
            return null;
        }

        $item = NavbarItem::query()
            ->where('url', 'IN', new Parameter(array_keys($drafts)))
            ->fetchOne();
        if (!$item instanceof NavbarItem || $item->url === null) {
            return null;
        }

        return Component::make('alert', 'structure-draft-link')
            ->props([
                'variant' => 'warning',
                'title' => 'admin-structure.alerts.draft_link_title',
                'text' => __('admin-structure.alerts.draft_link_text', [':title' => transValue($item->title)]),
            ])
            ->children(
                $ctx->can(EditTarget::PERMISSION)
                    ? [
                        Component::make('button', 'structure-draft-link-open')->props([
                            'label' => 'admin-structure.alerts.draft_link_action',
                            'variant' => 'secondary',
                            'href' => PageListPage::studioUrl($item->url),
                        ]),
                    ] : [],
            );
    }

    /** @return array{name: string, logo: string} */
    private function brand(): array
    {
        try {
            $brand = site_brand();

            return ['name' => $brand['name'], 'logo' => asset($brand['logo']['dark'])];
        } catch (Throwable) {
            return ['name' => (string) config('app.name'), 'logo' => ''];
        }
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        // One batch save per zone; the per-zone permission and the per-record
        // gates are enforced inside the handler.
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('saveStructure')->authorize('admin')->handler(SaveStructureAction::class),
        );
    }
}
