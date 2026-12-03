<?php

declare(strict_types = 1);

namespace Flute\Core\Optimize;

final class OptimizeService
{
    public function __construct(
        private readonly string $basePath,
    ) {
    }

    /**
     * @return list<string>
     */
    public function discoverProviderClasses(): array
    {
        $bootstrap = $this->basePath . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
        if (!is_file($bootstrap)) {
            return [];
        }

        $contents = file_get_contents($bootstrap);
        if (!is_string($contents)) {
            return [];
        }

        preg_match_all('/^use\s+\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/m', $contents, $uses, PREG_SET_ORDER);
        $imports = [];
        foreach ($uses as $use) {
            $separator = strrpos($use[1], '\\');
            $short = $separator === false ? $use[1] : substr($use[1], $separator + 1);
            $imports[( $use[2] ?? '' ) !== '' ? $use[2] : $short] = $use[1];
        }

        preg_match_all('/->serviceProvider\(([^:)]+)::class\)/', $contents, $matches);

        $classes = [];
        foreach ($matches[1] as $class) {
            $class = trim($class);
            $class = str_contains($class, '\\') ? ltrim($class, '\\') : $imports[$class] ?? $class;
            if ($class !== '') {
                $classes[] = $class;
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * @return array{config: int, listeners: int, providers: int}
     */
    public function run(): array
    {
        $config = ( new ConfigCompiler($this->basePath) )->compile();

        $providers = $this->discoverProviderClasses();
        $listeners = ( new ListenerMapCompiler() )->compile($providers);
        $manifest = ( new ProviderManifestCompiler() )->compile($providers);

        return [
            'config' => count($config),
            'listeners' => count($listeners),
            'providers' => count($manifest),
        ];
    }

    public function clear(): void
    {
        foreach ([CompiledPaths::config(), CompiledPaths::listeners(), CompiledPaths::providers()] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
