<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;

final class PackageRuntime
{
    public const IONCUBE_MARKER = '.flute-ioncube';

    public function __construct(
        public readonly string $php,
        public readonly string $threadSafety,
        public readonly bool $ionCube,
        public readonly bool $worker,
    ) {
    }

    public static function current(): self
    {
        return new self(
            PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            PHP_ZTS ? 'ts' : 'nts',
            self::loaderLoaded(),
            defined('FLUTE_WORKER') && FLUTE_WORKER === true,
        );
    }

    public static function loaderLoaded(): bool
    {
        return defined('FLUTE_IONCUBE_AVAILABLE') ? (bool) FLUTE_IONCUBE_AVAILABLE : extension_loaded('ionCube Loader');
    }

    public static function loaderVersion(): ?string
    {
        if (!self::loaderLoaded()) {
            return null;
        }
        $version = phpversion('ionCube Loader');

        return $version === false ? null : $version;
    }

    /** @return array{php_version: string, thread_safety: string} */
    public function target(): array
    {
        return ['php_version' => $this->php, 'thread_safety' => $this->threadSafety];
    }

    public function forQueue(): array
    {
        return $this->target() + ['ioncube' => $this->ionCube, 'worker' => $this->worker];
    }

    public static function fromQueue(mixed $runtime): self
    {
        if (
            !is_array($runtime)
            || !is_string($runtime['php_version'] ?? null)
            || !is_string($runtime['thread_safety'] ?? null)
            || !is_bool($runtime['ioncube'] ?? null)
            || !is_bool($runtime['worker'] ?? null)
        ) {
            return self::current();
        }

        return new self($runtime['php_version'], $runtime['thread_safety'], $runtime['ioncube'], $runtime['worker']);
    }

    public function assertIonCube(): void
    {
        if (!$this->ionCube || $this->worker) {
            throw new IonCubeUnavailableException($this->worker);
        }
    }
}
