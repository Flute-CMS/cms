<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;
use Flute\Core\App;
use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\ModulesManager\ModuleManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Config panel: engine and PHP versions, extensions, environment and module count.
 * Pure introspection with no DB: every source is read defensively, so a missing service degrades instead of throwing.
 */
final class ConfigCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        [$modulesTotal, $modulesActive, $modulesOk] = $this->modules();

        $this->setData([
            'engine_version' => App::VERSION,
            'app_name' => (string) $this->cfg('app.name', 'Flute'),
            'php_version' => PHP_VERSION,
            'php_sapi' => php_sapi_name(),
            'environment' => $this->environment(),
            'debug' => (bool) $this->cfg('app.debug', false),
            'performance' => function_exists('is_performance') ? (bool) is_performance() : false,
            'development' => (bool) $this->cfg('app.development_mode', false),
            'timezone' => (string) $this->cfg('app.timezone', date_default_timezone_get()),
            'locale' => (string) $this->cfg('lang.locale', 'en'),
            'modules_total' => $modulesTotal,
            'modules_active' => $modulesActive,
            'modules_ok' => $modulesOk,
            'ext_loaded_count' => count(get_loaded_extensions()),
            'ext_missing_required' => $this->missingRequired(),
            'extensions' => $this->extensions(),
        ]);
    }

    public function getName(): string
    {
        return 'config';
    }

    public function getToolbarSegment(): ?string
    {
        return (string) ( $this->get('engine_version') ?: App::VERSION );
    }

    public function getStatus(): string
    {
        return $this->getInt('ext_missing_required') > 0 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826'
            . ' 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94'
            . ' 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.572 1.065c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0'
            . ' 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.065 -2.572c-1.756 -.426 -1.756'
            . ' -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.572'
            . ' -1.065z"></path>'
            . '<circle cx="12" cy="12" r="3"></circle></svg>'
        );
    }

    private function cfg(string $key, mixed $default = null): mixed
    {
        try {
            return function_exists('config') ? config($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    /** dev|prod, honouring app.env if set, else inferring from development_mode. */
    private function environment(): string
    {
        $env = (string) ( $this->cfg('app.env', '') ?? '' );
        if ($env !== '') {
            return $env;
        }

        return $this->cfg('app.development_mode', false) ? 'dev' : 'prod';
    }

    /**
     * @return array{0:int,1:int,2:bool} [total, active, resolved-cleanly]
     */
    private function modules(): array
    {
        try {
            if (!function_exists('app') || !class_exists(ModuleManager::class)) {
                return [0, 0, false];
            }
            $modules = app(ModuleManager::class)->getModules();
            $total = $modules->count();
            $active = $modules->filter(static fn($m) => ( $m->status ?? '' ) === 'active')->count();

            return [$total, $active, true];
        } catch (\Throwable) {
            return [0, 0, false];
        }
    }

    /**
     * Extensions with load status; falls back to the loaded-extension list if the AboutSystem helper is absent.
     *
     * @return array<int,array{name:string,loaded:bool,required:bool,description:string}>
     */
    private function extensions(): array
    {
        try {
            if (class_exists(AboutSystemHelper::class)) {
                $out = [];
                foreach (AboutSystemHelper::getRequiredExtensions() as $name => $info) {
                    $out[] = [
                        'name' => (string) $name,
                        'loaded' => (bool) ( $info['loaded'] ?? false ),
                        'required' => (bool) ( $info['required'] ?? false ),
                        'description' => (string) ( $info['description'] ?? '' ),
                    ];
                }

                return $out;
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
        }

        return array_map(static fn(string $n) => [
            'name' => $n,
            'loaded' => true,
            'required' => false,
            'description' => '',
        ], get_loaded_extensions());
    }

    private function missingRequired(): int
    {
        $missing = 0;
        foreach ($this->extensions() as $ext) {
            if (( $ext['required'] ?? false ) && !( $ext['loaded'] ?? false )) {
                $missing++;
            }
        }

        return $missing;
    }
}
