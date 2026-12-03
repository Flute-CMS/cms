<?php

declare(strict_types = 1);

namespace Flute\Core\Optimize;

use Flute\Core\Contracts\ServiceProviderInterface;

final class ProviderManifestCompiler
{
    /**
     * @param list<string> $providerClasses
     * @return array<string, list<string>>
     */
    public function compile(array $providerClasses): array
    {
        $manifest = [];

        foreach ($providerClasses as $providerClass) {
            if (!class_exists($providerClass)) {
                continue;
            }

            $manifest[$providerClass] = $this->resolveContexts($providerClass);
        }

        $export = var_export($manifest, true);
        CompiledPaths::writeAtomic(
            CompiledPaths::providers(),
            "<?php\n\ndeclare(strict_types=1);\n\nreturn {$export};\n",
        );

        return $manifest;
    }

    /**
     * @param class-string $providerClass
     *
     * @return list<string>
     */
    private function resolveContexts(string $providerClass): array
    {
        if (!is_subclass_of($providerClass, ServiceProviderInterface::class)) {
            return ['always'];
        }

        try {
            $provider = new $providerClass();
            $contexts = $provider->contexts();
            if ($contexts !== []) {
                return array_values(array_unique(array_map('strval', $contexts)));
            }
        } catch (\Throwable) {
            return ['always'];
        }

        return ['always'];
    }
}
