<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use BadMethodCallException;
use Closure;
use ReflectionFunction;

trait MacroableTrait
{
    protected static array $macros = [];

    public static function macro(string $name, callable $macro): void
    {
        static::$macros[$name] = $macro;
    }

    public static function hasMacro(string $name): bool
    {
        return isset(static::$macros[$name]);
    }

    /**
     * @throws BadMethodCallException
     * @return mixed
     */
    public function __call(string $method, array $parameters)
    {
        if (!static::hasMacro($method)) {
            throw new BadMethodCallException("Method {$method} does not exist.");
        }

        $macro = static::$macros[$method];

        if ($macro instanceof Closure) {
            $reflection = new ReflectionFunction($macro);

            if ($reflection->isStatic()) {
                return $macro(...$parameters);
            }

            return $macro->call($this, ...$parameters);
        }

        return $macro(...$parameters);
    }

    /**
     * @throws BadMethodCallException
     * @return mixed
     */
    public static function __callStatic(string $method, array $parameters)
    {
        if (!static::hasMacro($method)) {
            throw new BadMethodCallException("Static method {$method} does not exist.");
        }

        $macro = static::$macros[$method];

        if ($macro instanceof Closure) {
            $reflection = new ReflectionFunction($macro);

            if (!$reflection->isStatic()) {
                $macro = $macro->bindTo(null, static::class);
            }
        }

        return $macro(...$parameters);
    }
}
