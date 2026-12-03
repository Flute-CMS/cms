<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use Flute\Core\App;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Contracts\ServiceProviderInterface;
use Flute\Core\Enums\AppEnvironment;
use Flute\Core\Enums\BootContext;
use Flute\Core\EventListenerRegistrar;
use Flute\Core\Kernel\ProviderBootProfiler;
use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Support\ExceptionReporter;
use Flute\Core\Support\FluteEventDispatcher;
use Flute\Core\Support\FluteRequest;
use Throwable;

/**
 * Service-provider lifecycle for {@see \Flute\Core\App}: register, boot, per-request boot.
 */
trait ManagesProvidersTrait
{
    /**
     * @var array<ServiceProviderInterface>
     */
    protected array $providers = [];

    /**
     * @var array Events in
     */
    protected array $listen = [];

    protected array $bootTimes = [];

    private bool $isBooted = false;

    /** @var array{0: BootContext, 1: array<string, list<string>>}|null one boot pass reads them once */
    private ?array $bootGate = null;

    private ProviderBootProfiler $providerBootProfiler;

    /** @param class-string<ServiceProviderInterface>|ServiceProviderInterface $provider */
    public function serviceProvider(string|ServiceProviderInterface $provider): App
    {
        if (getenv('FLUTE_TRACE_BOOT')) {
            fwrite(STDERR, 'REG ' . ( is_string($provider) ? $provider : get_class($provider) ) . '
');
        }
        $provider = is_string($provider) ? new $provider() : $provider;

        $this->providers[] = $provider;

        // Core providers fail closed: a half-registered kernel must never serve traffic.
        $provider->register($this->getContainerBuilder());

        return $this;
    }

    public function bootServiceProviders(): void
    {
        if ($this->isBooted) {
            return;
        }

        $workerBoot = defined('FLUTE_WORKER') && FLUTE_WORKER;
        $sessionStartedBy = null;

        foreach ($this->providers as $key => $provider) {
            if (getenv('FLUTE_TRACE_BOOT')) {
                fwrite(STDERR, 'BOOT ' . get_class($provider) . '
');
            }
            $startTime = microtime(true);

            // Core providers fail closed (see serviceProvider()); the front controller renders the 500.
            $className = $provider::class;

            $provider->setApp($this);
            $this->listen = array_merge_recursive($this->listen, $provider->getEventListeners());

            if (!$this->shouldBootProvider($provider)) {
                continue;
            }

            $provider->boot($this->container);

            // Config and the request exist now: a stored page for this visitor is sent here, and the rest of the boot is skipped.
            if (
                !$workerBoot
                && $provider instanceof \Flute\Core\ServiceProviders\RequestServiceProvider
                && $this->serveStoredPage()
            ) {
                return;
            }

            // Compatibility net for providers that read user() or session() in boot(): the session would outlive the boot pass and break the first request.
            if ($workerBoot && !$sessionStartedBy && session_status() === PHP_SESSION_ACTIVE) {
                $sessionStartedBy = $className;
            }

            $this->bootTimes[$className] = round(microtime(true) - $startTime, 3);
        }

        $this->initializeEventListeners();

        if ($workerBoot && $sessionStartedBy !== null) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }

            $_SESSION = [];

            if (function_exists('logs')) {
                logs('modules')->warning(
                    $sessionStartedBy
                    . ' reads request state (user()/session()/request()) inside boot(), which runs '
                    . 'once per worker. Its request-dependent half is skipped in worker mode — move it to '
                    . 'bootRequest() from Flute\Core\Contracts\RequestBootableInterface.',
                );
            }
        }

        $this->isBooted = true;

        // The component table every request starts from; bootRequest() (the admin) and a theme check change it later.
        $compiler = \Flute\Core\Template\Template::getInitializedInstance()?->getBlade()->compiler();
        if ($compiler instanceof \Flute\Core\Template\TemplateCompiler) {
            $compiler->rememberBootTable();
        }

        // What the boot read from the cache is kept together for the next request (see BundlesBootReads).
        if ($this->container->has(\Flute\Core\Cache\CacheManager::class)) {
            try {
                $this->container
                    ->get(\Flute\Core\Cache\CacheManager::class)
                    ->getAdapter()
                    ->endBoot();
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — no cache driver was created during this boot.
            }
        }

        $this->providerBootProfiler->save($this->bootTimes);
    }

    /**
     * Runs the per-request half of every provider that opted into {@see RequestBootableInterface}.
     */
    public function bootRequestProviders(): void
    {
        foreach ($this->providers as $provider) {
            if (!$provider instanceof RequestBootableInterface) {
                continue;
            }

            try {
                $provider->bootRequest($this->container);
            } catch (Throwable $e) {
                if (function_exists('is_debug') && is_debug()) {
                    throw $e;
                }

                ExceptionReporter::report($e, 'provider.bootRequest');
            }
        }

        // Module providers boot in ModuleRegister, not App::$providers, so they need this pass; it runs after the core sweep.
        ModuleRegister::bootModuleRequestProviders($this->container);
    }

    public static function getProviderBootTimesStats(): array
    {
        return ( new ProviderBootProfiler() )->getStats();
    }

    public function isBooted(): bool
    {
        return $this->isBooted;
    }

    public function getBootTimes(): array
    {
        return $this->bootTimes;
    }

    public function getBootTime(string $key): int
    {
        return $this->bootTimes[$key] ?? 0;
    }

    private function shouldBootProvider(ServiceProviderInterface $provider): bool
    {
        // A worker serves front, admin and API from one boot: gate nothing here, bootRequest() decides per request.
        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            return true;
        }

        $this->bootGate ??= [$this->resolveBootContext(), $this->loadProviderManifest()];
        [$context, $manifest] = $this->bootGate;

        $contexts = $manifest[$provider::class] ?? $provider->contexts();

        return $context->shouldBoot($contexts);
    }

    private function resolveBootContext(): BootContext
    {
        $isCli = php_sapi_name() === 'cli' || defined('STDIN');

        if ($isCli) {
            return BootContext::Cli;
        }

        try {
            $path = $this->container->get(FluteRequest::class)->getPathInfo();
        } catch (Throwable) {
            return BootContext::Front;
        }

        return BootContext::resolve(false, $path);
    }

    /**
     * @return array<string, list<class-string>>
     */
    private function loadCompiledListenerMap(): array
    {
        $path = CompiledPaths::listeners();
        if (!$this->shouldUseCompiledArtifacts() || !is_file($path)) {
            return [];
        }

        $map = require $path;

        return is_array($map) ? $map : [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function loadProviderManifest(): array
    {
        $path = CompiledPaths::providers();
        if (!$this->shouldUseCompiledArtifacts() || !is_file($path)) {
            return [];
        }

        $manifest = require $path;

        return is_array($manifest) ? $manifest : [];
    }

    private function shouldUseCompiledArtifacts(): bool
    {
        if (getenv('FLUTE_TESTING') === '1' || ( $_ENV['FLUTE_TESTING'] ?? null ) === '1') {
            return false;
        }

        $env = AppEnvironment::fromName((string) ( getenv('APP_ENV') ?: $_ENV['APP_ENV'] ?? 'production' ));

        return !$env->isDev();
    }

    protected function initializeEventListeners(): void
    {
        /** @var FluteEventDispatcher $dispatcher */
        $dispatcher = $this->container->get(FluteEventDispatcher::class);

        $events = $this->listen;
        $compiledListeners = $this->loadCompiledListenerMap();
        if ($compiledListeners !== []) {
            $events = array_merge_recursive($compiledListeners, $events);
        }

        ( new EventListenerRegistrar($dispatcher, $this->container) )->register($events);
    }
}
