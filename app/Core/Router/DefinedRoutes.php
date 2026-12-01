<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

/** One scan's #[Route] definitions by controller, indexed so the router can answer for them unbuilt. */
final class DefinedRoutes
{
    /**
     * @param array<array-key, mixed> $definitions
     * @return array{routes: array<string, list<array<string, mixed>>>, hash: string, sections: array<string, string>,
     *     names: array<string, int>, open: list<int>} names and unnamed section routes by position in the scan
     */
    public static function index(array $definitions): array
    {
        $routes = [];
        foreach ($definitions as $definition) {
            if (isset($definition['class'], $definition['method'], $definition['methods'], $definition['uri'])) {
                $class = (string) $definition['class'];
                unset($definition['class']);
                $routes[$class][] = $definition;
            }
        }

        $sections = [];
        $names = [];
        $open = [];
        $position = 0;
        foreach ($routes as $list) {
            foreach ($list as $definition) {
                $uri = '/' . trim((string) $definition['uri'], '/');
                if (preg_match_all(SectionAddress::PLACEHOLDER, $uri, $found, PREG_SET_ORDER) > 0) {
                    foreach ($found as $match) {
                        $sections[$match[1]] ??= $match[2];
                    }
                    if (empty($definition['name'])) {
                        $open[] = $position++;

                        continue;
                    }
                }
                $names[self::name($uri, $definition)] = $position++;
            }
        }

        return [
            'routes' => $routes,
            'hash' => hash('xxh128', serialize($routes)),
            'sections' => $sections,
            'names' => $names,
            'open' => $open,
        ];
    }

    /** @param array<string, mixed> $definition */
    public static function name(string $uri, array $definition): string
    {
        return !empty($definition['name'])
            ? (string) $definition['name']
            : 'route_' . md5($uri . implode(',', (array) $definition['methods']));
    }

    /**
     * @param array<string, list<array<string, mixed>>> $routes
     * @return array{0: string, 1: int}|null controller and offset of the definition at $position
     */
    public static function at(array $routes, int $position): ?array
    {
        foreach ($routes as $class => $list) {
            $count = count($list);
            if ($position < $count) {
                return [$class, $position];
            }
            $position -= $count;
        }

        return null;
    }
}
