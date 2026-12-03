<?php

declare(strict_types = 1);

namespace Flute\Core\Optimize;

use ReflectionClass;

final class ListenerMapCompiler
{
    /**
     * @param list<string> $providerClasses
     * @return array<string, list<string>>
     */
    public function compile(array $providerClasses): array
    {
        $map = [];

        foreach ($providerClasses as $providerClass) {
            if (!class_exists($providerClass)) {
                continue;
            }

            $reflection = new ReflectionClass($providerClass);
            if (!$reflection->hasProperty('listen')) {
                continue;
            }

            $property = $reflection->getProperty('listen');
            $defaultProperties = $reflection->getDefaultProperties();
            $listeners = $defaultProperties['listen'] ?? [];
            if (!is_array($listeners)) {
                continue;
            }

            foreach ($listeners as $event => $eventListeners) {
                if (!is_string($event) || !is_array($eventListeners)) {
                    continue;
                }

                foreach ($eventListeners as $listener) {
                    if (!is_string($listener) || $listener === '') {
                        continue;
                    }

                    $map[$event] ??= [];
                    if (!in_array($listener, $map[$event], true)) {
                        $map[$event][] = $listener;
                    }
                }
            }
        }

        $export = var_export($map, true);
        CompiledPaths::writeAtomic(
            CompiledPaths::listeners(),
            "<?php\n\ndeclare(strict_types=1);\n\nreturn {$export};\n",
        );

        return $map;
    }
}
