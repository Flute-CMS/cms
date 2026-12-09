<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Payment\Pages\GatewayAddPage;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Wizard step 'Provider': searchable provider cards; ready ones first, then payment modules to install, site region first.
 */
final class ProviderPicker
{
    public const FORM_ID = 'gateway-add-provider';

    public const STATUS_ID = 'gateway-add-install';

    private const W = 'admin-payment.wizard.provider.';

    /** @return list<Component> */
    public static function step(PageContext $ctx): array
    {
        if ($ctx->input('_fragment') === self::STATUS_ID) {
            session()->close();

            return [self::status($ctx)];
        }

        $installing = self::installing($ctx);
        $canInstall = $ctx->can('admin.boss');
        $ready = self::readyCards();
        $keySet = PlatformCatalogSource::connected();
        $modules = PaymentProviders::modules($ctx->input('refresh') === '1');
        $home = PaymentProviders::homeRegion();
        $more = array_map(static fn(array $m): array => self::moduleCard($m, $canInstall, $home), $modules);
        $notice = match (true) {
            $more !== [] => null,
            !$keySet => 'no_key',
            !PaymentProviders::catalogAnswered() => 'offline',
            default => null,
        };

        if ($ready === [] && $more === []) {
            return [self::empty($notice)];
        }

        $regions = array_values(array_unique(array_merge(...array_column([...$ready, ...$more], 'regions') ?: [[]])));

        $list = Component::make('raw', self::FORM_ID . '-list')->props([
            'html' => (string) view('admin-payment::wizard.providers', [
                'ready' => $ready,
                'more' => $more,
                'regions' => count($regions) > 1 ? self::regionOrder($regions, $home) : [],
                'installing' => $installing,
                'statusUrl' => $installing !== ''
                    ? GatewayAddPage::stepUrl('provider')
                    . '&installing='
                    . rawurlencode($installing)
                    . '&_fragment='
                    . self::STATUS_ID
                    : '',
                'canInstall' => $canInstall,
                'browseAll' => $keySet,
            ])->toHtml(),
        ]);

        return [
            Form::make(self::FORM_ID)
                ->action(GatewayAddPage::actionUrl('pickProvider'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    $list,
                    ...( $notice !== null ? [self::notice($notice)] : [] ),
                    Component::make('wizard-footer', self::FORM_ID . '-footer')->props([
                        'back' => null,
                        'label' => 'admin.wizard.continue',
                        'secondary' => ['label' => self::W . 'details', 'href' => '#'],
                    ]),
                ]),
            ...( $installing !== '' ? [self::status()] : [] ),
        ];
    }

    /**
     * Install progress, polled by the step; answers ready + data-next once the driver is registered, or failed + the reason.
     */
    public static function status(?PageContext $ctx = null): Component
    {
        $draft = GatewayAddDraft::get();
        $key = (string) ( $draft['installing'] ?? '' );
        $module = (string) ( $draft['module'] ?? $key );
        $job = (string) ( $draft['job'] ?? '' );
        $state = 'pending';
        $next = '';
        $error = '';

        if ($key !== '' && self::isActive([$key, $module])) {
            $known = array_map('strval', (array) ( $draft['known'] ?? [] ));
            $fresh = array_values(array_diff(PaymentProviders::driverKeys(), $known));
            // A module bringing several drivers goes back to the list to pick one.
            $driver = count($fresh) === 1 ? $fresh[0] : '';
            $state = 'ready';
            $next = $driver !== '' && GatewayAddDraft::allowsDriver($driver)
                ? GatewayAddPage::stepUrl('currency') . '&driver=' . rawurlencode($driver)
                : GatewayAddPage::stepUrl('provider');
        } elseif ($key !== '' && $job !== '') {
            $run = $ctx !== null && $ctx->can('admin.boss')
                ? ModuleInstallRunner::drive($job)
                : ModuleInstallRunner::state($job);
            $error = match ($run['state']) {
                ModuleInstallRunner::FAILED => $run['error'],
                // Installed without an error, but the module is not on.
                ModuleInstallRunner::DONE => self::isActive([$key, $module])
                    ? ''
                    : (string) __(self::W . 'install_failed_logs'),
                default => '',
            };
            $state = $error !== '' ? 'failed' : 'pending';
        }

        return Component::make('raw', self::STATUS_ID)->props([
            'html' => (string) view('admin-payment::wizard.install-status', [
                'id' => self::STATUS_ID,
                'state' => $state,
                'next' => $next,
                'error' => $error,
            ])->render(),
        ]);
    }

    /**
     * Is one of these module keys installed and on? (A marketplace slug and
     * the installed key may differ, and differ in case.)
     *
     * @param list<string> $keys
     */
    private static function isActive(array $keys): bool
    {
        try {
            /** @var ModuleManager $manager */
            $manager = app(ModuleManager::class);
            foreach ($manager->getModules() as $module) {
                foreach ($keys as $key) {
                    if (
                        $key !== ''
                        && strcasecmp($module->key, $key) === 0
                        && $module->status === ModuleManager::ACTIVE
                    ) {
                        return true;
                    }
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /** The module the wizard is installing, when the URL and the session agree on it. */
    private static function installing(PageContext $ctx): string
    {
        $key = (string) $ctx->input('installing', '');
        $draft = (string) ( GatewayAddDraft::get()['installing'] ?? '' );

        return $key !== '' && strcasecmp($key, $draft) === 0 ? $draft : '';
    }

    /** The driver to go on with when there is nothing to choose: one ready provider and no module to install. */
    public static function onlyDriver(): ?string
    {
        $drivers = array_keys(PaymentProviders::drivers());

        return count($drivers) === 1 && GatewayAddDraft::gateway() === null && PaymentProviders::modules() === []
            ? (string) $drivers[0]
            : null;
    }

    /** @return list<array<string, mixed>> */
    private static function readyCards(): array
    {
        $cards = [];

        // The gateway this wizard already saved stays reachable after a refresh.
        $own = GatewayAddDraft::gateway();
        if ($own !== null && !$own->enabled) {
            $cards[] = self::card(
                value: 'resume',
                name: (string) __(self::W . 'resume', [':name' => $own->name]),
                line: (string) __(self::W . 'resume_desc'),
                logo: PaymentProviders::logoFor($own->adapter),
                cta: 'admin.wizard.continue',
            );
        }

        $drivers = [];
        foreach (PaymentProviders::drivers() as $key => $name) {
            $definition = DriverFields::definition((string) $key);
            $drivers[] = self::card(
                value: 'driver:' . $key,
                name: $name,
                line: $definition !== null ? DriverSummary::line($definition) : '',
                logo: PaymentProviders::logoFor((string) $key),
                cta: 'admin.wizard.continue',
                regions: $definition !== null ? DriverSummary::regions($definition) : [],
                search: $definition !== null ? DriverSummary::search($name, $definition) : '',
            );
        }
        usort($drivers, static fn(array $a, array $b): int => strcmp(
            mb_strtolower((string) $a['name']),
            mb_strtolower((string) $b['name']),
        ));

        return [...$cards, ...$drivers];
    }

    /**
     * @param array<string, mixed> $m {@see PaymentProviders::modules()} row
     * @return array<string, mixed>
     */
    private static function moduleCard(array $m, bool $canInstall, string $home): array
    {
        $local = $m['source'] === 'local';
        $paid = $m['status'] === 'paid';
        $line = array_filter([
            in_array($home, $m['regions'], true) ? '' : (string) __(self::W . 'regions.' . $m['regions'][0]),
            ...array_map(static fn(string $k): string => (string) __(self::W . 'methods.' . $k), $m['methods']),
            (string) $m['host'],
        ]);

        return self::card(
            value: 'module:' . $m['key'],
            name: (string) $m['name'],
            line: implode(' · ', $line),
            logo: $m['logo'],
            cta: match (true) {
                $paid => self::W . 'open_market',
                $local => self::W . 'enable_continue',
                default => self::W . 'install_continue',
            },
            badge: match (true) {
                $paid => ['label' => self::W . 'badge_paid', 'tone' => 'plain'],
                $local && $m['status'] === ModuleManager::NOTINSTALLED => [
                    'label' => self::W . 'badge_on_disk',
                    'tone' => 'muted',
                ],
                $local => ['label' => self::W . 'badge_disabled', 'tone' => 'muted'],
                default => ['label' => self::W . 'badge_free', 'tone' => 'muted'],
            },
            action: $paid ? 'pickProvider' : 'enableProviderModule',
            more: (string) $m['more'],
            regions: $m['regions'],
            search: (string) $m['search'],
            disabled: !$paid && !$canInstall,
        );
    }

    /**
     * @param list<string> $regions
     * @param array{label: string, tone: string}|null $badge
     * @return array<string, mixed>
     */
    private static function card(
        string $value,
        string $name,
        string $line,
        ?string $logo,
        string $cta,
        ?array $badge = null,
        string $action = 'pickProvider',
        string $more = '',
        array $regions = [],
        string $search = '',
        bool $disabled = false,
    ): array {
        return [
            'value' => $value,
            'name' => $name,
            'line' => $line,
            'logo' => $logo,
            'initial' => mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1)),
            'cta' => (string) __($cta),
            'badge' => $badge,
            'action' => GatewayAddPage::actionUrl($action),
            'more' => $more,
            'regions' => $regions,
            'search' => $search !== '' ? $search : mb_strtolower($name . ' ' . $value),
            'disabled' => $disabled,
        ];
    }

    /**
     * @param list<string> $regions
     * @return list<string>
     */
    private static function regionOrder(array $regions, string $home): array
    {
        usort($regions, static fn(string $a, string $b): int => ( $b === $home ) <=> ( $a === $home ));

        return $regions;
    }

    /** Below the ready list: why there is nothing to install, with the one fix. */
    private static function notice(string $kind): Component
    {
        return Component::make('alert', self::FORM_ID . '-notice')
            ->props([
                'variant' => 'info',
                'text' => self::W . ( $kind === 'no_key' ? 'no_key_text' : 'offline_text' ),
            ])
            ->children(
                $kind === 'no_key'
                    ? [Component::make('button', 'gateway-add-notice-connect')->props([
                        'label' => 'admin-marketplace.connect.action',
                        'icon' => 'sl.linear.key',
                        'variant' => 'secondary',
                        'surface' => FluteKeySurface::ID,
                    ])]
                    : [],
            );
    }

    /** Nothing to connect and nothing to install: say why and offer the fix. */
    private static function empty(?string $notice): Component
    {
        // Every installed provider already has a record: send the admin to it instead of the marketplace.
        if (PaymentProviders::driverKeys() !== []) {
            return Component::make('empty-state', 'gateway-add-empty')
                ->props([
                    'icon' => 'sl.linear.card',
                    'title' => self::W . 'all_connected_title',
                    'description' => self::W . 'all_connected_text',
                ])
                ->children([
                    Component::make('button', 'gateway-add-list')->props([
                        'label' => self::W . 'open_list',
                        'variant' => 'primary',
                        'href' => (string) url('/admin/payment/gateways'),
                    ]),
                    Component::make('button', 'gateway-add-browse')->props([
                        'label' => self::W . 'browse',
                        'variant' => 'secondary',
                        'href' => (string) url('/admin/marketplace'),
                    ]),
                ]);
        }

        if ($notice === 'no_key') {
            return Component::make('empty-state', 'gateway-add-no-key')
                ->props([
                    'icon' => 'sl.linear.key',
                    'title' => self::W . 'no_key_title',
                    'description' => self::W . 'no_key_text',
                ])
                ->children([
                    Component::make('button', 'gateway-add-connect')->props([
                        'label' => 'admin-marketplace.connect.action',
                        'icon' => 'sl.linear.key',
                        'variant' => 'primary',
                        'surface' => FluteKeySurface::ID,
                    ]),
                ]);
        }

        if ($notice === 'offline') {
            return Component::make('empty-state', 'gateway-add-offline')
                ->props([
                    'icon' => 'sl.linear.cloud-cross',
                    'title' => 'admin-marketplace.offline.title',
                    'description' => 'admin-marketplace.offline.text',
                ])
                ->children([
                    Component::make('button', 'gateway-add-retry')->props([
                        'label' => 'admin-marketplace.offline.retry',
                        'icon' => 'sl.linear.refresh',
                        'variant' => 'primary',
                        'href' => GatewayAddPage::stepUrl('provider') . '&refresh=1',
                    ]),
                ]);
        }

        return Component::make('empty-state', 'gateway-add-empty')
            ->props([
                'icon' => 'sl.linear.card',
                'title' => self::W . 'empty_title',
                'description' => self::W . 'empty_text',
            ])
            ->children([
                Component::make('button', 'gateway-add-browse')->props([
                    'label' => self::W . 'browse',
                    'variant' => 'primary',
                    'href' => (string) url('/admin/marketplace'),
                ]),
            ]);
    }
}
