<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Pages;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ProductFacts;
use Flute\Admin\Packages\Marketplace\Support\ProductHeader;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;

/**
 * Product page of one marketplace module (/admin/marketplace/{slug}); lifecycle actions sit in the header.
 */
final class MarketplaceModulePage extends Page
{
    /** Header and body are both reloaded after an action: the page header must stay a direct page child. */
    public const HEAD = 'marketplace-module-header';

    public const VIEW = 'marketplace-module';

    public function title(): ?string
    {
        return 'admin-modules.extensions.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public static function url(string $slug): string
    {
        return (string) url('/admin/marketplace/' . rawurlencode($slug));
    }

    public function schema(PageContext $ctx): Schema
    {
        $module = ( new MarketplaceCatalog() )->detail((string) $ctx->routeParam('slug', ''));

        if ($module === null) {
            return Schema::make([
                $this->header('admin-marketplace.messages.module_not_found', null),
                Component::make('stack', self::VIEW)->children([
                    Component::make('empty-state', 'marketplace-module-missing')->props([
                        'icon' => 'sl.linear.widget',
                        'title' => 'admin-marketplace.messages.module_not_found',
                        'description' => 'admin-marketplace.view.not_found_text',
                    ]),
                ]),
            ]);
        }

        $header = $this->header((string) $module['name'], self::subtitle($module))->prop(
            'status',
            ProductHeader::status($module),
        );
        foreach (ProductHeader::buttons(
            'marketplace-module',
            $module,
            $this->more($module),
            $this->secondary($module),
        ) as $button) {
            $header->child($button);
        }

        return Schema::make([
            $header,
            Component::make('split', self::VIEW)
                ->props(['side' => 'md', 'sticky' => true])
                ->children([
                    Component::make('raw', 'marketplace-product')->props([
                        'html' => view('admin-marketplace::product', ['module' => $module])->render(),
                    ]),
                    Component::make('card', 'marketplace-module-facts')
                        ->props(['title' => 'admin-marketplace.labels.details'])
                        ->child(Component::make('fact-list', 'marketplace-module-fact-list')->props([
                            'items' => ProductFacts::for($module),
                        ])),
                ]),
        ]);
    }

    /** What the product does in one line; without that line, who made it and what it is. */
    public static function subtitle(array $row): string
    {
        $summary = (string) ( $row['page']['summary'] ?? '' );
        if ($summary !== '') {
            return $summary;
        }

        return implode(' · ', array_filter([
            (string) ( $row['author'] ?? '' ),
            (string) ( $row['categoryLabel'] ?? '' ),
            __('admin-marketplace.labels.downloads_count', [
                'count' => (int) ( $row['downloads'] ?? 0 ),
                'n' => number_format((int) ( $row['downloads'] ?? 0 ), 0, '.', ' '),
            ]),
        ]));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        MarketplaceListPage::registerRecordActions($registry);

        return $registry;
    }

    private function header(string $title, ?string $description): Component
    {
        return Component::make('page-header', self::HEAD)->props([
            'title' => $title,
            'description' => $description,
            'back' => ['label' => 'admin-modules.tabs.browse', 'href' => (string) url('/admin/marketplace')],
        ]);
    }

    /**
     * @param array<string, mixed> $module
     * @return list<array<string, mixed>>
     */
    private function more(array $module): array
    {
        if (empty($module['isInstalled'])) {
            return [];
        }

        $name = (string) $module['name'];
        $slug = (string) $module['slug'];
        $items = [[
            'label' => 'admin-marketplace.actions.open_installed',
            'icon' => 'sl.linear.widget',
            'href' => (string) url('/admin/modules/' . rawurlencode((string) $module['key'])),
        ]];

        if (!empty($module['isActive'])) {
            $items[] = [
                'label' => 'admin-marketplace.actions.disable',
                'icon' => 'sl.linear.pause',
                'action' => 'deactivateModule',
                'rowId' => $slug,
                'confirm' => __('admin-marketplace.messages.deactivate_confirm', ['module' => $name]),
            ];
        }

        $items[] = [
            'label' => 'admin-marketplace.actions.uninstall',
            'icon' => 'sl.linear.trash-bin-trash',
            'action' => 'uninstallModule',
            'rowId' => $slug,
            'confirm' => __('admin-marketplace.messages.uninstall_confirm', ['module' => $name]),
            'danger' => true,
        ];

        return $items;
    }

    /**
     * A paid module can still be installed by a site whose key owns it.
     *
     * @param array<string, mixed> $module
     * @return array<string, mixed>|null
     */
    private function secondary(array $module): ?array
    {
        if (( $module['state'] ?? '' ) !== 'available' || empty($module['isPaid']) || !empty($module['owned'])) {
            return null;
        }

        return [
            'label' => 'admin-marketplace.actions.install_owned',
            'icon' => 'sl.linear.download',
            'action' => 'installModule',
            'rowId' => (string) $module['slug'],
            'confirm' => __('admin-marketplace.messages.install_confirm', ['module' => (string) $module['name']]),
        ];
    }
}
