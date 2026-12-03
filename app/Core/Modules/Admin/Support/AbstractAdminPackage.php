<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Flute\Admin\Contracts\AdminPackageInterface;
use InvalidArgumentException;
use ReflectionClass;

abstract class AbstractAdminPackage implements AdminPackageInterface
{
    /**
     * @var array<string,bool>
     */
    public static array $flushedLocales = [];

    protected int $defaultCacheDuration = 36000;

    private array $loaded = [];

    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin'];
    }

    /**
     * {@inheritdoc}
     */
    public function getMenuItems(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function registerServiceProviders(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function boot(): void
    {
    }

    /** Lower numbers load first. */
    public function getPriority(): int
    {
        return 100;
    }

    /**
     * @param string $file The path to the routes file relative to the package's base path.
     *
     * @throws InvalidArgumentException If the file does not exist.
     */
    public function loadRoutesFromFile(string $file): void
    {
        $fullPath = $this->getBasePath() . DIRECTORY_SEPARATOR . $file;

        $router = router();
        // @mago-expect lint:prefer-static-closure — included routes inherit the package instance.
        $router->reuseRouteRegistration($fullPath, function () use ($fullPath, $router): void {
            if (!is_readable($fullPath) || !is_file($fullPath)) {
                throw new InvalidArgumentException("Routes file does not exist: {$fullPath}");
            }

            require $fullPath;
        });
    }

    /**
     * @param array $routes An array of routes to be loaded.
     */
    public function loadRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            router()->addRoute($route['method'], $route['uri'], $route['action']);
        }
    }

    /**
     * @param string $viewDirectory The directory where the package's views are located relative to the base path.
     * @param string $namespace The namespace to assign to the views.
     */
    public function loadViews(string $viewDirectory, string $namespace): void
    {
        $fullPath = $this->getBasePath() . DIRECTORY_SEPARATOR . $viewDirectory;

        if (!is_dir($fullPath)) {
            if (function_exists('logs')) {
                logs()->warning("Admin package view directory does not exist: {$fullPath}");
            }

            return;
        }

        try {
            template()->addNamespace($namespace, $fullPath);
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning("Failed to register admin view namespace {$namespace}: " . $e->getMessage());
            }
        }
    }

    /**
     * @param string $langDirectory The directory where the package's language files are located relative to the base path.
     *
     * @throws InvalidArgumentException If the language directory does not exist.
     */
    public function loadTranslations(string $langDirectory): void
    {
        if (isset($this->loaded['translations'])) {
            return;
        }

        $fullPath = $this->getBasePath() . DIRECTORY_SEPARATOR . $langDirectory;
        if (!is_dir($fullPath)) {
            return;
        }

        translation()->loadTranslationsFromDirectory($fullPath, $this->defaultCacheDuration);
        $this->loaded['translations'] = true;
    }

    public function registerScss(string $assetsFile): void
    {
        $fullPath = rtrim($this->getBasePath() . DIRECTORY_SEPARATOR . $assetsFile, DIRECTORY_SEPARATOR);

        if (!file_exists($fullPath)) {
            throw new InvalidArgumentException("Assets file does not exist: {$fullPath}");
        }

        template()->getTemplateAssets()->addScssFile($fullPath, 'admin');
    }

    public function getBasePath(): string
    {
        $reflection = new ReflectionClass($this);

        $file = $reflection->getFileName();
        if ($file === false) {
            throw new \LogicException(static::class . ' has no source file');
        }

        return dirname($file);
    }
}
