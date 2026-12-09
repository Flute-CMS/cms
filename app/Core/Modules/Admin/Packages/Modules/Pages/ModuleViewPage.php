<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Pages;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Marketplace\Pages\MarketplaceModulePage;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ProductHeader;
use Flute\Admin\Packages\Modules\Support\DependencyPrompt;
use Flute\Admin\Packages\Modules\Support\ModuleFootprint;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Home\Setup\SetupStep;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * One module of this site on its own URL (/admin/modules/{key}), laid out like its catalogue page.
 */
final class ModuleViewPage extends Page
{
    /** Header and body are both reloaded after an action: the page header must stay a direct page child. */
    public const HEAD = 'module-header';

    public const VIEW = 'module-view';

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
        return (string) url('/admin/modules/' . rawurlencode($key));
    }

    public function schema(PageContext $ctx): Schema
    {
        $module = ModuleResolver::resolve((string) $ctx->routeParam('key', ''));

        if ($module === null) {
            return Schema::make([
                $this->header('admin-modules.messages.module_not_found', null),
                Component::make('stack', self::VIEW)->children([
                    Component::make('empty-state', 'module-missing')->props([
                        'icon' => 'sl.linear.widget',
                        'title' => 'admin-modules.messages.module_not_found',
                        'description' => 'admin-modules.view.not_found_text',
                    ]),
                ]),
            ]);
        }

        $manager = app(ModuleManager::class);
        $catalog = new MarketplaceCatalog();
        $market = PlatformCatalogSource::connected() ? $catalog->findByKey($module->key) : null;
        $market = $market !== null ? $catalog->enrich($market) : null;

        $settings = $module->status === ModuleManager::ACTIVE ? SettingsPlacement::moduleHref($module, $ctx) : '';

        $header = $this->header($module->title(), implode(' · ', array_filter([
            implode(', ', array_map('strval', $module->authors)),
            'v' . ( $module->installedVersion ?? $module->version ),
        ])))->prop('status', $this->badge($module, $market));

        foreach ($this->buttons($module, $market, $settings) as $button) {
            $header->child($button);
        }

        return Schema::make([
            $header,
            Component::make('split', self::VIEW)
                ->props(['side' => 'md', 'sticky' => true])
                ->children([
                    Component::make('raw', 'module-view-main')->props([
                        'html' => view('admin-modules::view', [
                            'module' => $module,
                            'market' => $market,
                            'settings' => $settings,
                            'routes' => ModuleFootprint::routes($module),
                            'requirements' => ModuleFootprint::requirements($module, $manager),
                            'dependents' => ModuleFootprint::dependents($module, $manager),
                            'next' => $this->nextSteps($module, $ctx),
                        ])->render(),
                    ]),
                    Component::make('card', 'module-facts')
                        ->props(['title' => 'admin-marketplace.labels.details'])
                        ->child(Component::make('fact-list', 'module-fact-list')->props([
                            'items' => $this->facts($module, $market),
                        ])),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        ModuleListPage::registerRecordActions($registry);

        return $registry;
    }

    private function header(string $title, ?string $description): Component
    {
        return Component::make('page-header', self::HEAD)->props([
            'title' => $title,
            'description' => $description,
            'back' => ['label' => 'admin-modules.tabs.installed', 'href' => (string) url('/admin/modules')],
        ]);
    }

    /**
     * @param array<string, mixed>|null $market
     * @return array{label: string, tone: string}
     */
    private function badge(ModuleInformation $module, ?array $market): array
    {
        if ($module->needsAdaptation()) {
            return ['label' => 'admin-modules.legacy.status', 'tone' => 'warning'];
        }

        if ($module->licenceWithheld) {
            return ['label' => 'admin-modules.licence.status', 'tone' => 'warning'];
        }

        if ($market !== null && !empty($market['needsUpdate'])) {
            return ['label' => 'admin-marketplace.state.update', 'tone' => 'warning'];
        }

        return match ($module->status) {
            ModuleManager::ACTIVE => ['label' => 'admin-marketplace.state.active', 'tone' => 'success'],
            ModuleManager::DISABLED => ['label' => 'admin-marketplace.state.disabled', 'tone' => 'muted'],
            default => ['label' => 'admin-modules.status.not_installed', 'tone' => 'muted'],
        };
    }

    /**
     * Header actions: the more-menu, the on/off secondary, and one primary (settings, turn on, update or install).
     *
     * @param array<string, mixed>|null $market
     * @param string $settings where "Settings" leads, '' = no such button
     * @return list<Component>
     */
    private function buttons(ModuleInformation $module, ?array $market, string $settings): array
    {
        $key = $module->key;
        $installed = $module->status !== ModuleManager::NOTINSTALLED;
        $localUpdate =
            $installed
            && !$module->needsAdaptation()
            && !$module->licenceWithheld
            && $module->installedVersion !== null
            && $module->installedVersion !== $module->version;
        $more = [];

        if ($localUpdate) {
            $more[] = $this->cta('updateModule', 'admin-modules.view.apply_files', 'sl.linear.refresh-circle', $key);
        }
        if ($market !== null) {
            $more[] = [
                'label' => 'admin-modules.view.in_catalog',
                'icon' => 'sl.linear.widget',
                'href' => MarketplaceModulePage::url((string) $market['slug']),
            ];
        }
        if ($module->url !== '') {
            $more[] = [
                'label' => 'admin-theme.view.homepage',
                'icon' => 'sl.linear.square-arrow-right-up',
                'href' => $module->url,
                'external' => true,
            ];
        }
        if ($installed) {
            $more[] = $this->cta('uninstallModule', 'admin-modules.actions.delete', 'sl.linear.trash-bin-trash', $key)
            + ['confirm' => 'admin-modules.confirmations.delete', 'danger' => true];
        }

        $secondary = null;
        $primary = null;

        if ($module->needsAdaptation()) {
            $primary = [
                'label' => 'admin-modules.legacy.how_to',
                'icon' => 'sl.linear.square-arrow-right-up',
                'href' => ModuleNeedsAdaptationException::docsUrl(),
                'external' => true,
            ];
        } elseif ($module->licenceWithheld) {
            $secondary = $this->cta('disableModule', 'admin-marketplace.actions.disable', 'sl.linear.pause', $key);
            $primary = [
                'label' => 'admin-modules.licence.renew',
                'icon' => 'sl.linear.arrow-right-up',
                'href' => app(ModuleLicence::class)->renewUrl(),
                'external' => true,
            ];
        } elseif ($module->status === ModuleManager::ACTIVE) {
            $secondary = $this->cta('disableModule', 'admin-marketplace.actions.disable', 'sl.linear.pause', $key);
            if ($settings !== '') {
                $primary = [
                    'label' => 'admin-modules.actions.settings',
                    'icon' => 'sl.linear.settings',
                    'href' => (string) url($settings),
                ];
            }
        } elseif ($module->status === ModuleManager::DISABLED) {
            $primary = $this->cta('activateModule', 'admin-marketplace.actions.enable', 'sl.linear.play', $key);
            $prompt = DependencyPrompt::confirm($module);
            if ($prompt !== null) {
                $primary += ['confirm' => $prompt, 'confirmTone' => 'primary'];
            }
        } else {
            $primary = $this->cta('installModule', 'admin-modules.actions.install', 'sl.linear.download', $key)
            + [
                'confirm' => DependencyPrompt::confirm($module),
                'confirmTone' => 'primary',
            ];
        }

        // A newer catalogue release outranks everything: its page shows what changed first.
        if ($market !== null && !empty($market['needsUpdate'])) {
            if ($primary !== null) {
                $more = [$primary, ...$more];
            }
            $primary = [
                'label' => __('admin-marketplace.actions.update_to', ['version' => $market['version']]),
                'icon' => 'sl.linear.refresh-circle',
                'href' => MarketplaceModulePage::url((string) $market['slug']),
            ];
        }

        $buttons = [];
        if ($more !== []) {
            $buttons[] = Component::make('raw', 'module-more')->props([
                'html' => (string) view('admin::ui.more-menu', ['items' => $more])->render(),
            ]);
        }
        if ($secondary !== null) {
            $buttons[] = ProductHeader::button('module-secondary', $secondary, 'secondary');
        }
        if ($primary !== null) {
            $buttons[] = ProductHeader::button('module-primary', $primary, 'primary');
        }

        return $buttons;
    }

    /**
     * The module's own rows of the launch checklist: a module registers them under keys prefixed with its lowercased key.
     *
     * @return list<array{title: string, description: string, href: ?string, docs: ?string, done: bool}>
     */
    private function nextSteps(ModuleInformation $module, PageContext $ctx): array
    {
        if ($module->status !== ModuleManager::ACTIVE) {
            return [];
        }
        $prefix = strtolower($module->key) . '.';
        $steps = array_values(array_filter(
            app(SetupChecklist::class)->all(),
            static fn(SetupStep $step): bool => str_starts_with($step->key, $prefix) && $ctx->can($step->permission),
        ));
        usort($steps, static fn(SetupStep $a, SetupStep $b): int => $a->order <=> $b->order);

        return array_map(static fn(SetupStep $step): array => [
            'title' => $step->title,
            'description' => $step->description,
            'href' => str_starts_with($step->href, 'surface:') ? null : (string) url($step->href),
            'docs' => $step->docs !== null ? Docs::url($step->docs) : null,
            'done' => $step->isDone(),
        ], $steps);
    }

    /** @return array<string, mixed> */
    private function cta(string $action, string $label, string $icon, string $key): array
    {
        return ['label' => $label, 'icon' => $icon, 'action' => $action, 'rowId' => $key];
    }

    /**
     * @param array<string, mixed>|null $market
     * @return list<array<string, string>>
     */
    private function facts(ModuleInformation $module, ?array $market): array
    {
        $installed = $module->status !== ModuleManager::NOTINSTALLED;
        $facts = [
            [
                'label' => $installed ? 'admin-marketplace.labels.installed_version' : 'admin-modules.table.version',
                'value' => 'v' . ( $module->installedVersion ?? $module->version ),
            ],
        ];

        if ($module->installedVersion !== null && $module->installedVersion !== $module->version) {
            $facts[] = ['label' => 'admin-modules.view.files_version', 'value' => 'v' . $module->version];
        }
        if ($market !== null) {
            $facts[] = ['label' => 'admin-marketplace.labels.latest_version', 'value' => 'v' . $market['version']];
            $facts[] = [
                'label' => 'admin-marketplace.labels.downloads',
                'value' => number_format((int) $market['downloads'], 0, '.', ' '),
            ];
        }

        $facts[] = [
            'label' => 'admin-modules.modal.module_authors',
            'value' => implode(', ', array_map('strval', $module->authors)),
        ];
        if ($installed && $module->createdAt !== null) {
            $facts[] = [
                'label' => 'admin-modules.view.installed_at',
                'value' => $module->createdAt->format(default_date_format(true)),
            ];
        }
        $facts[] = ['label' => 'admin-modules.view.key', 'value' => $module->key, 'copy' => '1'];

        return $facts;
    }
}
