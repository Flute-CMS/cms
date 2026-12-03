<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Pages;

use Flute\Admin\Packages\Marketplace\Pages\MarketplaceModulePage;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ProductFacts;
use Flute\Admin\Packages\Marketplace\Support\ProductHeader;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;

/**
 * Catalogue theme on its own URL: gallery, live demo, colour schemes, install and apply.
 */
final class ThemeMarketPage extends Page
{
    public const HEAD = 'theme-market-header';

    public const VIEW = 'theme-market';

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
        return (string) url('/admin/themes/market/' . rawurlencode($slug));
    }

    public function schema(PageContext $ctx): Schema
    {
        $catalog = new MarketplaceCatalog();
        $theme = $catalog->findTheme((string) $ctx->routeParam('slug', ''));

        if ($theme === null) {
            return Schema::make([
                Component::make('page-header', self::HEAD)->props([
                    'back' => ['label' => 'admin-modules.tabs.themes', 'href' => (string) url('/admin/themes')],
                    'title' => 'admin-theme.market.not_found',
                ]),
                Component::make('stack', self::VIEW)->children([
                    Component::make('empty-state', 'theme-market-missing')->props([
                        'icon' => 'sl.linear.palette',
                        'title' => 'admin-theme.market.not_found',
                        'description' => 'admin-theme.market.not_found_text',
                    ]),
                ]),
            ]);
        }

        $theme = $catalog->enrich($theme);

        $demo = $theme['demoUrl'] !== ''
            ? [
                'label' => 'admin-marketplace.actions.demo',
                'icon' => 'sl.linear.eye',
                'href' => $theme['demoUrl'],
                'external' => true,
            ]
            : null;

        $header = Component::make('page-header', self::HEAD)->props([
            'back' => ['label' => 'admin-modules.tabs.themes', 'href' => (string) url('/admin/themes')],
            'title' => $theme['name'],
            'description' => MarketplaceModulePage::subtitle($theme),
            'status' => ProductHeader::status($theme),
        ]);
        foreach (ProductHeader::buttons('theme-market', $theme, [], $demo) as $button) {
            $header->child($button);
        }

        return Schema::make([
            $header,
            Component::make('split', self::VIEW)
                ->props(['side' => 'md', 'sticky' => true])
                ->children([
                    Component::make('raw', 'theme-market-product')->props([
                        'html' => view('admin-marketplace::product', ['module' => $theme])->render(),
                    ]),
                    Component::make('card', 'theme-market-facts')
                        ->props(['title' => 'admin-marketplace.labels.details'])
                        ->child(Component::make('fact-list', 'theme-market-fact-list')->props([
                            'items' => ProductFacts::for($theme),
                        ])),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        ThemeListPage::registerRecordActions($registry);

        return $registry;
    }
}
