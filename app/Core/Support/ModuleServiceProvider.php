<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\ModulesManager\Contracts\ModuleServiceProviderInterface;
use Flute\Core\Support\Concerns\HandlesModuleAssets;
use Flute\Core\Support\Concerns\HandlesModuleBootstrap;
use Flute\Core\Support\Concerns\HandlesModuleMeta;
use Flute\Core\Support\Concerns\HandlesModulePaths;
use Flute\Core\Support\Concerns\HandlesModuleResources;
use Flute\Core\Support\Concerns\HandlesModuleRoutes;

/**
 * Abstract base for module providers. Composed from Handles* traits.
 */
abstract class ModuleServiceProvider implements ModuleServiceProviderInterface
{
    use HandlesModuleAssets;
    use HandlesModuleBootstrap;
    use HandlesModuleMeta;
    use HandlesModulePaths;
    use HandlesModuleResources;
    use HandlesModuleRoutes;

    /**
     * @var array|string[]
     */
    public array $extensions = [];

    protected ?string $moduleName = '';

    protected string $moduleVersion = '';

    private ?ModuleLayout $layout = null;

    protected ?string $namespace = '';

    protected array $listen = [];

    protected array $updateChannel = [];

    /**
     * @var int Default cache duration in seconds.
     */
    protected int $defaultCacheDuration = 3600;

    /**
     * @var array Runtime cache for directories
     */
    private array $directoryCache = [];

    /**
     * @var array<string, string> Runtime cache for module paths
     */
    private array $modulePathCache = [];

    private ?bool $skipsScss = null;

    /**
     * @var array Track loaded resources to prevent duplicate loading
     */
    private array $loadedStatus = [];

    protected function layout(): ModuleLayout
    {
        return $this->layout ??= ModuleLayout::of(
            $this->getModuleName(),
            $this->moduleVersion,
            $this->getModulePath(),
            $this->defaultCacheDuration,
        );
    }

    protected function isFrontendHtmlRequest(): bool
    {
        if (is_cli() || is_admin_path()) {
            return false;
        }

        $request = request();
        $path = '/' . ltrim($request->getPathInfo(), '/');

        if (
            $path === '/api'
            || str_starts_with($path, '/api/')
            || $path === '/live'
            || str_starts_with($path, '/live/')
            || $path === '/wire'
            || str_starts_with($path, '/wire/')
            || $request->isPrefetch()
            || !$request->headers->has('HX-Request') && $request->isXmlHttpRequest()
        ) {
            return false;
        }

        $accept = (string) $request->headers->get('Accept', '');

        return $accept === '' || str_contains($accept, 'text/html') || str_contains($accept, '*/*');
    }

    protected function isApiLikeRequest(): bool
    {
        if (is_cli()) {
            return false;
        }

        $path = '/' . ltrim(request()->getPathInfo(), '/');

        return $path === '/api' || str_starts_with($path, '/api/');
    }

    protected function isInfrastructureCliCommand(): bool
    {
        if (!is_cli()) {
            return false;
        }

        $command = (string) ( $_SERVER['argv'][1] ?? '' );

        return in_array($command, ['route:list', 'cache:clear', 'cache:warmup', 'cache:prune'], true);
    }

    /**
     * Default no-op, so declaring RequestBootableInterface never breaks an existing provider.
     */
    public function bootRequest(\DI\Container $container): void
    {
    }
}
