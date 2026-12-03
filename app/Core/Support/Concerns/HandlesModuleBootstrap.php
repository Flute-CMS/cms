<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns;

use Exception;
use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\SurfaceScanner;

trait HandlesModuleBootstrap
{
    /**
     * @throws Exception
     */
    public function bootstrapModule(): void
    {
        $bootstrapCacheKey = "module.{$this->getModuleName()}.bootstrapped";
        if (isset($this->loadedStatus[$bootstrapCacheKey])) {
            return;
        }

        try {
            $manifest = $this->getModuleManifest();

            if ($manifest['hasEntities']) {
                $this->loadEntities();
            }
            if ($manifest['hasConfigs']) {
                $this->loadConfigs();
            }
            if ($manifest['hasTranslations']) {
                $this->loadTranslations();
            }
            if ($manifest['hasViewPages']) {
                $this->loadViewPages();
            }
            if ($manifest['hasControllers']) {
                $this->loadRouterAttributes();
            }
            if ($manifest['hasComponents']) {
                $this->loadComponents();
            }
            if ($manifest['hasWidgets']) {
                $this->loadWidgets();
            }
            if ($manifest['hasSurfaces']) {
                $this->loadSurfaces();
            }

            $this->loadedStatus[$bootstrapCacheKey] = true;
        } catch (\Throwable $e) {
            logs('modules')->error("Error bootstrapping module {$this->getModuleName()}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            ModuleRegister::markDegraded($this->getModuleName(), $e);

            if (is_debug()) {
                throw $e;
            }
        }
    }

    public function loadSurfaces(): void
    {
        $surfacesCacheKey = "module.{$this->getModuleName()}.surfaces_loaded";
        if (isset($this->loadedStatus[$surfacesCacheKey])) {
            return;
        }

        try {
            app(SurfaceScanner::class)->scanCached(
                app(SurfaceRegistry::class),
                [$this->getModulePath('Surfaces')],
                "Flute\\Modules\\{$this->getModuleName()}\\Surfaces",
            );

            $this->loadedStatus[$surfacesCacheKey] = true;
        } catch (\Throwable $e) {
            logs('modules')->error("Error loading surfaces in module {$this->getModuleName()}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            ModuleRegister::markDegraded($this->getModuleName(), $e);

            if (is_debug()) {
                throw $e;
            }
        }
    }

    protected function getModuleManifest(): array
    {
        $layout = $this->layout();
        $exists = $layout->exists();

        return [
            'hasEntities' => $exists && $layout->hasDir('database/Entities'),
            'hasConfigs' => $exists && $layout->hasDir('Resources/config'),
            'hasTranslations' => $exists && $layout->hasDir('Resources/lang'),
            'hasViewPages' => $exists && $layout->hasDir('Resources/pages'),
            'hasControllers' => $exists && ( $layout->hasDir('Http/Controllers') || $layout->hasDir('Controllers') ),
            'hasComponents' => $exists && $layout->hasDir('Components'),
            'hasWidgets' => $exists && $layout->hasDir('Widgets'),
            'hasSurfaces' => $exists && $layout->hasDir('Surfaces'),
        ];
    }

    public function register(\DI\Container $container): void
    {
    }

    public function boot(\DI\Container $container): void
    {
        $this->bootstrapModule();
    }
}
