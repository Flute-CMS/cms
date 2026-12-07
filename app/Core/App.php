<?php

declare(strict_types = 1);

/**
 * @author Flames <flamesworkk@gmail.com>
 *
 * @copyright 2026 Flute
 */

namespace Flute\Core;

use Composer\Autoload\ClassLoader;
use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Kernel\ProviderBootProfiler;
use Flute\Core\Kernel\ResponseCompressor;
use Flute\Core\Traits\ContainerTrait;
use Flute\Core\Traits\HandlesRequestTrait;
use Flute\Core\Traits\LangTrait;
use Flute\Core\Traits\LoggerTrait;
use Flute\Core\Traits\ManagesProvidersTrait;
use Flute\Core\Traits\RouterTrait;
use Flute\Core\Traits\ThemeTrait;
use Symfony\Component\Console\Application;

final class App
{
    use ContainerTrait;
    use RouterTrait;
    use ThemeTrait;
    use LangTrait;
    use LoggerTrait;
    use ManagesProvidersTrait;
    use HandlesRequestTrait;

    public const PERFORMANCE_MODE = 'performance';

    private static ?App $instance = null;

    public const DEFAULT_MODE = 'default';

    /**
     * @var string
     */
    public const VERSION = '2.0.1-beta.10';

    protected string $basePath = BASE_PATH;

    protected ?Application $consoleApplication = null;

    private ClassLoader $loader;

    public function __construct(ClassLoader $loader)
    {
        $this->loader = $loader;

        $this->responseCompressor = new ResponseCompressor();
        $this->pageCacheStore = new PageCacheStore();
        $this->providerBootProfiler = new ProviderBootProfiler();

        $this->_setContainer();
    }

    public function getLoader(): ClassLoader
    {
        return $this->loader;
    }

    public static function getInstance(): App
    {
        if (is_null(self::$instance)) {
            self::$instance = new self(require BASE_PATH . 'vendor/autoload.php');
        }

        return self::$instance;
    }

    public static function setInstance(?App $app = null): ?App
    {
        return self::$instance = $app;
    }

    public function setBasePath(string $basePath): void
    {
        $this->basePath = $basePath;

        $this->containerBuilder->addDefinitions([
            'base_path' => $this->basePath,
        ]);
    }

    public function getBasePath(): string
    {
        return $this->basePath;
    }

    public function bind(string $key, mixed $value): App
    {
        $this->container->set($key, $value);

        return $this;
    }

    public function debug(bool $debug = true): void
    {
        if (function_exists('ini_set')) {
            ini_set('display_errors', $debug ? '1' : '0');
            ini_set('display_startup_errors', $debug ? '1' : '0');
        }

        error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

        $this->bind('debug', (string) $debug);
    }

    /**
     * Always creates a new instance, unlike get().
     * @param array<string, mixed> $parameters
     * @throws NotFoundException|DependencyException
     */
    public function make(
        string $abstract,
        array $parameters = [],
        bool $throwException = false,
    ): mixed {
        try {
            return $this->container->make($abstract, $parameters);
        } catch (NotFoundException|DependencyException $e) {
            if (function_exists('logs')) {
                logs()->emergency($e->getMessage());
            }

            if ($throwException) {
                throw $e;
            }
        }

        return null;
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    public function getVersion(): string
    {
        return self::VERSION;
    }

    /**
     * @throws \Exception
     */
    public function buildContainer(): void
    {
        self::mergeDefinitionSources($this->containerBuilder);
        $this->setContainer($this->containerBuilder->build());
    }

    /**
     * One array instead of sixty: autowired lookups otherwise scan every source. Later arrays still win.
     */
    private static function mergeDefinitionSources(\DI\ContainerBuilder $builder): void
    {
        try {
            $property = new \ReflectionProperty(\DI\ContainerBuilder::class, 'definitionSources');
            $merged = [];
            foreach ((array) $property->getValue($builder) as $definitions) {
                if (!is_array($definitions)) {
                    return;
                }
                $merged = $definitions + $merged;
            }
            $property->setValue($builder, $merged === [] ? [] : [$merged]);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the sources stay as they were added.
        }
    }

    public function getConsole(): Application
    {
        if ($this->consoleApplication === null) {
            $this->consoleApplication = new Application('Flute CLI', self::VERSION);
            $this->bind(Application::class, $this->consoleApplication);
            $this->bind('console', $this->consoleApplication);
        }

        return $this->consoleApplication;
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    /** @param array<mixed> $args */
    public function __call(string $name, array $args): mixed
    {
        return $this->get($name);
    }

    protected function _setContainer(): void
    {
        $containerBuilder = new \DI\ContainerBuilder();

        $containerBuilder->addDefinitions([
            self::class => $this,
            'app' => \DI\get(self::class),
        ]);

        if (!( php_sapi_name() === 'cli' || defined('STDIN') )) {
            $containerBuilder->writeProxiesToFile(
                true,
                BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'proxies',
            );
        }

        $this->setContainerBuilder($containerBuilder);
    }
}
