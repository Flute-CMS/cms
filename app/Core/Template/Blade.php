<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\View\View;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Factory;
use Illuminate\View\ViewServiceProvider;

/**
 * The Blade engine outside Laravel: a container with the three services the view provider asks for, and the factory it builds.
 *
 * @mixin Factory
 */
final class Blade
{
    private Factory $factory;

    private BladeCompiler $compiler;

    /**
     * @param list<string>|string $viewPaths
     */
    public function __construct(
        array|string $viewPaths,
        string $cachePath,
        Container $container = new FluteBladeApplication(),
    ) {
        $container->bindIf('files', static fn() => new Filesystem());
        $container->bindIf('events', static fn() => new Dispatcher());
        $container->bindIf(
            'config',
            static fn() => new Repository([
                'view.paths' => (array) $viewPaths,
                'view.compiled' => $cachePath,
            ]),
        );

        // The view provider builds its engines from the global container, not from the one it was given.
        Container::setInstance($container);
        // @phpstan-ignore argument.type (the facades and the view provider use only the container part of an application)
        Facade::setFacadeApplication($container);
        // @phpstan-ignore argument.type
        ( new ViewServiceProvider($container) )->register();

        $this->factory = $container->get('view');
        $this->compiler = $container->get('blade.compiler');
    }

    public function make(string $view, array $data = [], array $mergeData = []): View
    {
        return $this->factory->make($view, $data, $mergeData);
    }

    public function render(string $view, array $data = [], array $mergeData = []): string
    {
        return $this->make($view, $data, $mergeData)->render();
    }

    public function compiler(): BladeCompiler
    {
        return $this->compiler;
    }

    public function directive(string $name, callable $handler): void
    {
        $this->compiler->directive($name, $handler);
    }

    public function if(string $name, callable $callback): void
    {
        $this->compiler->if($name, $callback);
    }

    /**
     * @param array<mixed> $params
     */
    public function __call(string $method, array $params): mixed
    {
        return $this->factory->{$method}(...$params);
    }
}
