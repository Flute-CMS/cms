<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Middlewares;

use Closure;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class IsInstalledMiddleware extends BaseMiddleware
{
    public function __construct(
        private ?InstallerConfig $installerConfig = null,
        private ?string $storagePath = null,
        private ?Closure $existingInstallProbe = null,
    ) {
    }

    public function handle(
        FluteRequest $request,
        Closure $next,
        mixed ...$args,
    ): \Symfony\Component\HttpFoundation\Response {
        $lockFile = $this->storagePath() . '/.installed';
        $marked = file_exists($lockFile);
        $isInstalled = $this->isConfiguredAsInstalled() || $marked;

        // A site installed before the marker was written gets it here: it keeps the wizard shut if config is lost.
        if ($isInstalled && !$marked) {
            @file_put_contents($lockFile, (string) time());
        }

        if (!$isInstalled) {
            if ($this->hasExistingInstallData()) {
                return new Response(
                    'Existing installation detected. Use the CLI install reset command before reinstalling.',
                    403,
                );
            }

            return new RedirectResponse('/install');
        }

        return $next($request);
    }

    private function isConfiguredAsInstalled(): bool
    {
        if ($this->installerConfig !== null) {
            return $this->installerConfig->isInstalled();
        }

        return function_exists('is_installed') && is_installed();
    }

    private function hasExistingInstallData(): bool
    {
        if ($this->existingInstallProbe !== null) {
            return (bool) ( $this->existingInstallProbe )();
        }

        if (!function_exists('db')) {
            return false;
        }

        try {
            $database = db();
            if (!$database->hasTable('users')) {
                return false;
            }

            return $database->select('id')->from('users')->limit(1)->fetchAll() !== [];
        } catch (Throwable) {
            return false;
        }
    }

    private function storagePath(): string
    {
        if ($this->storagePath !== null) {
            return rtrim(str_replace('\\', '/', $this->storagePath), '/');
        }

        if (function_exists('storage_path')) {
            return storage_path();
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 5);

        return rtrim(str_replace('\\', '/', $basePath), '/') . '/storage';
    }
}
