<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Scheduler\TaskScheduler;

final class PlatformSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'platform';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.cpu', 90)
            ->navGroup(self::N . 'advanced')
            ->docs(self::G . 'performance', 'site/settings-advanced#cron')
            ->docs(self::G . 'debug', 'site/settings-advanced#debug')
            ->banner('debug', '1', 'admin-main-settings.banners.debug_on', 'danger')
            ->notice(static function (): ?Component {
                // The debug banner outranks this one: one banner per section.
                if (!config('app.cron_mode') || config('app.debug') || !app(TaskScheduler::class)->isCronStale()) {
                    return null;
                }

                return Component::make('alert', 'settings-platform-cron')
                    ->props([
                        'variant' => 'warning',
                        'title' => 'admin-main-settings.notices.cron_title',
                        'text' => 'admin-main-settings.notices.cron_text',
                    ])
                    ->children(
                        user()->can('admin.boss')
                            ? [
                                Component::make('button', 'settings-platform-cron-tasks')->props([
                                    'label' => 'admin-main-settings.notices.cron_action',
                                    'variant' => 'secondary',
                                    'href' => (string) url('/admin/diagnostics/scheduler'),
                                ]),
                            ] : [],
                    );
            });
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.debug')
                ->sensitive()
                ->group(self::G . 'debug')
                ->control('switch')
                ->label(self::L . 'debug')
                ->help(self::H . 'debug'),
            $this
                ->defG('app.debug_ips')
                ->sensitive()
                ->group(self::G . 'debug')
                ->when('debug')
                ->control('multiselect')
                ->props($this->ipListProps())
                ->label(self::L . 'debug_ips')
                ->placeholder(self::P . 'ip_list')
                ->help(self::H . 'debug_ips'),
            $this
                ->defG('app.development_mode')
                ->sensitive()
                ->group(self::G . 'debug')
                ->control('switch')
                ->label(self::L . 'development_mode')
                ->help(self::H . 'development_mode'),

            $this
                ->defG('app.is_performance')
                ->group(self::G . 'performance')
                ->control('switch')
                ->label(self::L . 'is_performance')
                ->help(self::H . 'is_performance'),
            $this
                ->defG('app.cron_mode')
                ->sensitive()
                ->group(self::G . 'performance')
                ->control('switch')
                ->label(self::L . 'cron_mode')
                ->help(self::H . 'cron_mode'),
            $this
                ->defG('app.db_persistent')
                ->sensitive()
                ->group(self::G . 'performance')
                ->control('switch')
                ->label(self::L . 'db_persistent')
                ->help(self::H . 'db_persistent'),
            $this
                ->defG('delivery.compression')
                ->group(self::G . 'performance')
                ->control('select')
                ->options([
                    'auto' => __('admin-main-settings.options.delivery.auto'),
                    'php' => __('admin-main-settings.options.delivery.compression_php'),
                    'server' => __('admin-main-settings.options.delivery.compression_server'),
                ])
                ->props(['allowEmpty' => false])
                ->label(self::L . 'delivery_compression')
                ->help(self::H . 'delivery_compression')
                ->default('auto')
                ->advanced(),
            $this
                ->defG('delivery.early_hints')
                ->group(self::G . 'performance')
                ->control('select')
                ->options([
                    'auto' => __('admin-main-settings.options.delivery.auto'),
                    'on' => __('admin-main-settings.options.delivery.hints_on'),
                    'off' => __('admin-main-settings.options.delivery.hints_off'),
                ])
                ->props(['allowEmpty' => false])
                ->label(self::L . 'delivery_early_hints')
                ->help(self::H . 'delivery_early_hints')
                ->default('auto')
                ->advanced(),

            $this
                ->defG('app.auto_update')
                ->sensitive()
                ->group(self::G . 'updates')
                ->control('switch')
                ->label(self::L . 'auto_update')
                ->help(self::H . 'auto_update'),
            $this
                ->defG('app.create_backup')
                ->sensitive()
                ->group(self::G . 'updates')
                ->control('switch')
                ->label(self::L . 'create_backup')
                ->help(self::H . 'create_backup'),

            $this
                ->defG('app.convert_to_webp')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'convert_to_webp')
                ->help(self::H . 'convert_to_webp'),
            $this
                ->defG('assets.minify')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'minify')
                ->help(self::H . 'minify'),
            $this
                ->defG('assets.autoprefix')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'autoprefix')
                ->help(self::H . 'autoprefix'),
            $this
                ->defG('app.csrf_enabled')
                ->sensitive()
                ->advanced()
                ->control('switch')
                ->label(self::L . 'csrf_enabled')
                ->help(self::H . 'csrf_enabled')
                ->default(true),
            $this
                ->defG('app.share')
                ->sensitive()
                ->advanced()
                ->control('switch')
                ->label(self::L . 'share')
                ->help(self::H . 'share'),
        ];
    }
}
