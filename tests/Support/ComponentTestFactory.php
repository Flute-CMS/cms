<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Clickfwd\Yoyo\Component;
use Clickfwd\Yoyo\ComponentResolver;
use Clickfwd\Yoyo\Request;
use Clickfwd\Yoyo\Yoyo;
use Illuminate\Container\Container;

final class ComponentTestFactory
{
    /**
     * @template T of Component
     *
     * @param class-string<T> $class
     * @param array<string, mixed> $request
     *
     * @return T
     */
    public static function make(string $class, array $request = [], string $name = 'test.component'): Component
    {
        $container = new Container();
        $yoyo = new Yoyo($container);
        $yoyo->bindRequest(( new Request() )->mock($request, []));

        return new $class(new ComponentResolver(), 'test-id', $name);
    }
}
