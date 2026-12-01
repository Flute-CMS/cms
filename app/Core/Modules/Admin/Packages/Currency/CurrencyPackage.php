<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Currency\Surfaces\CurrencyFormSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Scheduler\TaskScheduler;

class CurrencyPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new CurrencyFormSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function boot(): void
    {
        if (config('app.cron_mode')) {
            app(TaskScheduler::class)
                ->add('core.currency-rates', static fn() => ( new CurrencyRateService() )->updateAutoRates())
                ->hourly()
                ->label('admin-diagnostics.scheduler.tasks.currency_rates');
        } elseif (!cache()->has('flute.currency_rates.cron')) {
            // Without cron the hourly refresh runs after the response: no visitor waits for the rates API.
            SWRQueue::queue('core.currency-rates', static function (): void {
                cache()->set('flute.currency_rates.cron', true, 3600);
                ( new CurrencyRateService() )->updateAutoRates();
            });
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.currency'];
    }

    public function getPriority(): int
    {
        return 18;
    }
}
