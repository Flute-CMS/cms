<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Optimize\OptimizeService;
use Flute\Core\Queue\Jobs\RefreshPageCache;
use Flute\Core\Services\CacheWarmupService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class OptimizeCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('optimize')
            ->setDescription('Precompile config, providers, views, and assets for production.')
            ->addOption(
                'warm-home',
                null,
                InputOption::VALUE_NONE,
                'Prepare the anonymous homepage at the configured URL in performance mode.',
            )
            ->setHelp('Run during deploy after composer install. Writes artifacts to storage/app/compiled/.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $basePath = defined('BASE_PATH') ? BASE_PATH : getcwd() . DIRECTORY_SEPARATOR;

        $stats = ( new OptimizeService($basePath) )->run();

        if (function_exists('is_installed') && is_installed() && function_exists('router')) {
            // Files put into a module by hand come without a new version: what was read from its folders is read again.
            foreach (app(ModuleManager::class)->getModules() as $module) {
                cache()->deleteByTag(CacheKeys::moduleTag((string) $module->key));
            }

            router()->warmupCompiledRoutes(false);
            router()->warmupCompiledRoutes(true);

            try {
                $warmup = app(CacheWarmupService::class);
                $warmup->warmupAssets();
                $io->writeln(sprintf('Compiled %d Blade views.', $warmup->warmupViews()));
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs('cron')->warning('Optimize warmup failed: ' . $e->getMessage());
                }
            }
        }

        $io->success(sprintf(
            'Compiled %d config files, %d listener events, %d providers.',
            $stats['config'],
            $stats['listeners'],
            $stats['providers'],
        ));

        if ($input->getOption('warm-home') && is_installed()) {
            try {
                $io->writeln(
                    RefreshPageCache::warmHome()
                        ? 'Anonymous homepage cached.'
                        : 'Anonymous homepage unavailable for caching.',
                );
            } catch (Throwable $e) {
                $io->warning($e->getMessage());
            }
        }

        return Command::SUCCESS;
    }
}
