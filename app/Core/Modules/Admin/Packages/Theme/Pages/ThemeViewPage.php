<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Pages;

use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ProductHeader;
use Flute\Admin\Packages\Theme\Queries\ThemeListQuery;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Theme\ThemeManager;
use Throwable;

/**
 * One theme of this site on its own URL; its actions are the list page's own record actions.
 */
final class ThemeViewPage extends Page
{
    /** Header and body are both reloaded after an action: the page header must stay a direct page child. */
    public const HEAD = 'theme-header';

    public const VIEW = 'theme-view';

    public function title(): ?string
    {
        return 'admin-modules.extensions.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public static function url(string $key): string
    {
        return (string) url('/admin/themes/' . rawurlencode($key));
    }

    public function schema(PageContext $ctx): Schema
    {
        $theme = ( new ThemeListQuery() )->findByKey((string) $ctx->routeParam('key', ''));

        if ($theme === null) {
            return Schema::make([
                Component::make('page-header', self::HEAD)->props([
                    'back' => ['label' => 'admin-modules.tabs.themes', 'href' => (string) url('/admin/themes')],
                    'title' => 'admin-theme.messages.not_found',
                ]),
                Component::make('stack', self::VIEW)->children([
                    Component::make('empty-state', 'theme-missing')->props([
                        'icon' => 'sl.linear.palette',
                        'title' => 'admin-theme.messages.not_found',
                        'description' => 'admin-theme.view.not_found_text',
                    ]),
                ]),
            ]);
        }

        $market = $this->marketRow((string) $theme['key']);

        $header = Component::make('page-header', self::HEAD)->props([
            'back' => ['label' => 'admin-modules.tabs.themes', 'href' => (string) url('/admin/themes')],
            'title' => $theme['name'],
            'description' => implode(' · ', array_filter([(string) $theme['author'], 'v' . $theme['version']])),
            'status' => match ((string) $theme['status']) {
                ThemeManager::ACTIVE => ['label' => 'admin-theme.index.current', 'tone' => 'success'],
                ThemeManager::DISABLED => ['label' => 'admin-theme.status.inactive', 'tone' => 'muted'],
                default => ['label' => 'admin-theme.status.not_installed', 'tone' => 'muted'],
            },
        ]);
        foreach ($this->buttons($theme, $market) as $button) {
            $header->child($button);
        }

        return Schema::make([
            $header,
            Component::make('split', self::VIEW)
                ->props(['side' => 'md', 'sticky' => true])
                ->children([
                    Component::make('raw', 'theme-view-main')->props([
                        'html' => view('admin-theme::view', ['theme' => $theme, 'market' => $market])->render(),
                    ]),
                    Component::make('card', 'theme-facts')
                        ->props(['title' => 'admin-marketplace.labels.details'])
                        ->child(Component::make('fact-list', 'theme-fact-list')->props([
                            'items' => $this->facts($theme, $market),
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

    /** @return array<string, mixed>|null the catalogue entry of this theme, when it has one */
    private function marketRow(string $key): ?array
    {
        if (!PlatformCatalogSource::connected()) {
            return null;
        }

        foreach (( new MarketplaceCatalog() )->themes() as $row) {
            if (strcasecmp((string) $row['key'], $key) === 0) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>      $theme
     * @param array<string, mixed>|null $market
     * @return list<Component>
     */
    private function buttons(array $theme, ?array $market): array
    {
        $key = (string) $theme['key'];
        $status = (string) $theme['status'];
        $more = [];

        if (( $theme['homepage'] ?? '' ) !== '') {
            $more[] = [
                'label' => 'admin-theme.view.homepage',
                'icon' => 'sl.linear.square-arrow-right-up',
                'href' => $theme['homepage'],
                'external' => true,
            ];
        }

        if (empty($theme['isDefault']) && user()->can('admin.boss')) {
            $more[] = [
                'label' => __('studio-themes.download'),
                'icon' => 'sl.linear.download',
                'href' => (string) url('admin/themes/' . $key . '/export'),
            ];
        }

        if ($status !== ThemeManager::ACTIVE && empty($theme['isDefault'])) {
            $more[] = [
                'label' => 'admin-theme.buttons.delete',
                'icon' => 'sl.linear.trash-bin-trash',
                'action' => 'uninstallTheme',
                'rowId' => $key,
                'confirm' => 'admin-theme.confirms.delete',
                'danger' => true,
            ];
        }

        $primary = match ($status) {
            ThemeManager::ACTIVE => [
                'label' => 'admin-marketplace.actions.customize',
                'icon' => 'sl.linear.palette',
                'href' => (string) url(StudioInjector::urlOf('/', [], StudioInjector::SHELL)),
            ],
            ThemeManager::DISABLED => [
                'label' => 'admin-marketplace.actions.apply',
                'icon' => 'sl.linear.check-circle',
                'action' => 'activateTheme',
                'rowId' => $key,
                'confirm' => __('admin-marketplace.messages.apply_confirm', ['theme' => $theme['name']]),
            ],
            default => [
                'label' => 'admin-theme.buttons.install',
                'icon' => 'sl.linear.download',
                'action' => 'installTheme',
                'rowId' => $key,
                'confirm' => 'admin-theme.confirms.install',
            ],
        };

        $buttons = [];
        if ($more !== []) {
            $buttons[] = Component::make('raw', 'theme-more')->props([
                'html' => (string) view('admin::ui.more-menu', ['items' => $more])->render(),
            ]);
        }

        if ($market !== null && !empty($market['needsUpdate'])) {
            $buttons[] = ProductHeader::button(
                'theme-update',
                [
                    'label' => __('admin-marketplace.actions.update_to', ['version' => $market['version']]),
                    'icon' => 'sl.linear.refresh-circle',
                    'action' => 'installMarketTheme',
                    'rowId' => $market['slug'],
                    'confirm' => __('admin-marketplace.messages.update_confirm', ['module' => $theme['name']]),
                ],
                'secondary',
            );
        }

        $buttons[] = ProductHeader::button('theme-primary', $primary, 'primary');

        return $buttons;
    }

    /**
     * @param array<string, mixed>      $theme
     * @param array<string, mixed>|null $market
     * @return list<array<string, string>>
     */
    private function facts(array $theme, ?array $market): array
    {
        [$status, $dot] = match ((string) $theme['status']) {
            ThemeManager::ACTIVE => ['admin-theme.status.active', 'success'],
            ThemeManager::DISABLED => ['admin-theme.status.inactive', 'muted'],
            default => ['admin-theme.status.not_installed', 'muted'],
        };

        try {
            $compatible = app(ThemeManager::class)->isThemeApiCompatible((string) $theme['key']);
        } catch (Throwable) {
            $compatible = true;
        }

        $facts = [
            ['label' => 'admin-marketplace.labels.status', 'value' => __($status), 'dot' => $dot],
            ['label' => 'admin-marketplace.labels.installed_version', 'value' => 'v' . $theme['version']],
        ];

        if ($market !== null) {
            $facts[] = ['label' => 'admin-marketplace.labels.latest_version', 'value' => 'v' . $market['version']];
        }

        $facts[] = ['label' => 'admin-marketplace.labels.author', 'value' => (string) $theme['author']];
        $facts[] = [
            'label' => 'admin-marketplace.labels.compatibility',
            'value' => __($compatible ? 'admin-theme.view.compatible' : 'admin-theme.view.incompatible'),
            'dot' => $compatible ? 'success' : 'warning',
        ];
        $facts[] = ['label' => 'admin-theme.view.key', 'value' => (string) $theme['key'], 'copy' => '1'];

        return $facts;
    }
}
