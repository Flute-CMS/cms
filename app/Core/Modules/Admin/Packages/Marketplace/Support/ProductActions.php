<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

use Flute\Admin\Packages\Modules\Support\DependencyPrompt;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * The one next step for a catalogue row, per lifecycle state, so every view offers the same verb.
 *
 * Returns `null` when nothing can be done here (incompatible). Shape:
 * `{label, icon, action?, href?, external?, confirm?, rowId, busy?, poll?}` —
 * `busy` + `poll` = an install in flight (a spinner that polls `poll`).
 */
final class ProductActions
{
    /**
     * @param array<string, mixed> $row normalized {@see MarketplaceCatalog} row
     * @return array<string, mixed>|null
     */
    public static function primary(array $row): ?array
    {
        $theme = ( $row['kind'] ?? '' ) === MarketplaceCatalog::KIND_THEME;
        $name = (string) ( $row['name'] ?? '' );
        $slug = (string) ( $row['slug'] ?? '' );

        return match ((string) ( $row['state'] ?? 'available' )) {
            // No action while it installs: a busy control that polls the install.
            'installing', 'preparing' => [
                'label' => 'admin-marketplace.state.' . $row['state'],
                'icon' => 'sl.linear.download',
                'busy' => true,
                'poll' => (string) url('/admin/marketplace/install-status?slug=' . rawurlencode($slug)),
            ],
            'failed' => self::action(
                'installModule',
                'admin-marketplace.actions.retry_install',
                'sl.linear.refresh',
                $slug,
                __('admin-marketplace.messages.install_confirm', ['module' => $name]),
            ),
            'update' => self::action(
                $theme ? 'installMarketTheme' : 'installModule',
                __('admin-marketplace.actions.update_to', ['version' => $row['version'] ?? '']),
                'sl.linear.refresh-circle',
                $slug,
                __('admin-marketplace.messages.update_confirm', ['module' => $name]),
            ),
            'active' => $theme
                ? self::link(
                    'admin-marketplace.actions.customize',
                    'sl.linear.palette',
                    (string) url(StudioInjector::urlOf('/', [], StudioInjector::SHELL)),
                )
                : self::link(
                    ( $row['settings'] ?? '' ) !== ''
                        ? 'admin-marketplace.actions.configure'
                        : 'admin-marketplace.actions.open',
                    ( $row['settings'] ?? '' ) !== '' ? 'sl.linear.settings' : 'sl.linear.arrow-right',
                    (string) url(
                        ( $row['settings'] ?? '' ) !== ''
                            ? $row['settings']
                            : '/admin/modules/' . rawurlencode((string) $row['key']),
                    ),
                ),
            'disabled' => $theme
                ? self::action(
                    'activateTheme',
                    'admin-marketplace.actions.apply',
                    'sl.linear.check-circle',
                    (string) $row['key'],
                    __('admin-marketplace.messages.apply_confirm', ['theme' => $name]),
                )
                : self::action(
                    'activateModule',
                    'admin-marketplace.actions.enable',
                    'sl.linear.play',
                    $slug,
                    self::dependencyPrompt($row) ?? __('admin-marketplace.messages.activate_confirm', [
                        'module' => $name,
                    ]),
                ),
            'rebuild' => self::link(
                'admin-modules.licence.domain_moving_action',
                'sl.linear.refresh-circle',
                (string) url('/admin/diagnostics/environment'),
            ),
            'unlicensed' => self::licence(),
            'incompatible' => null,
            default => !empty($row['isPaid']) && empty($row['owned'])
                ? self::link(
                    'admin-marketplace.actions.buy',
                    'sl.linear.cart-large-2',
                    (string) $row['marketUrl'],
                    true,
                )
                : self::action(
                    $theme ? 'installMarketTheme' : 'installModule',
                    'admin-marketplace.actions.install',
                    'sl.linear.download',
                    $slug,
                    ( $theme ? null : self::dependencyPrompt($row) ) ?? __(
                        $theme
                            ? 'admin-marketplace.messages.install_theme_confirm'
                            : 'admin-marketplace.messages.install_confirm',
                        [
                            'module' => $name,
                            'theme' => $name,
                        ],
                    ),
                ),
        };
    }

    /** @return array<string, mixed> */
    private static function licence(): array
    {
        $licence = app(ModuleLicence::class);

        return $licence->offDomain() !== null
            ? self::link(
                'admin-modules.licence.domain_mismatch_action',
                'sl.linear.settings',
                (string) url('/admin/main-settings'),
            )
            : self::link('admin-modules.licence.renew', 'sl.linear.cart-large-2', $licence->renewUrl(), true);
    }

    /**
     * Names what will come up with a module already on disk; for one still in the catalogue
     * the install job brings its dependencies itself.
     *
     * @param array<string, mixed> $row
     */
    private static function dependencyPrompt(array $row): ?string
    {
        $modules = app(ModuleManager::class);
        $key = (string) ( $row['key'] ?? '' );

        return $key !== '' && $modules->issetModule($key) ? DependencyPrompt::confirm($modules->getModule($key)) : null;
    }

    /** @return array<string, mixed> */
    private static function action(string $action, string $label, string $icon, string $rowId, string $confirm): array
    {
        // Every step offered here adds or turns something on, so its confirmation is not the red one of a removal.
        return [
            'label' => $label,
            'icon' => $icon,
            'action' => $action,
            'rowId' => $rowId,
            'confirm' => $confirm,
            'confirmTone' => 'primary',
        ];
    }

    /** @return array<string, mixed> */
    private static function link(string $label, string $icon, string $href, bool $external = false): array
    {
        return ['label' => $label, 'icon' => $icon, 'href' => $href, 'external' => $external];
    }
}
