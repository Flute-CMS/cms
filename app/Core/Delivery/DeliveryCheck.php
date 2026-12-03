<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use Flute\Core\Storage\PrivateExposure;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\Media\ImageVariants;
use Flute\Core\Update\Package\IonCubePaths;
use Throwable;

// No database, session or admin: the installer calls it before they exist.
final class DeliveryCheck
{
    /**
     * @param  array<string, mixed>             $server the request's server variables
     * @param  bool                             $probe  false: no self-request, only what the last check kept
     * @return list<array<string, mixed>>       {@see DeliveryAdvisor::advise()}, then {@see RuntimeAdvisor::advise()}
     */
    public static function report(array $server, bool $refresh = false, bool $probe = true): array
    {
        $env = ServerEnvironment::detect($server);
        $public = BASE_PATH . 'public/';
        $encodedPaths = IonCubePaths::currentRecommendation(BASE_PATH . 'app/Modules');

        return [
            ...DeliveryAdvisor::advise($env, $probe ? self::facts($env, $refresh) : DeliveryState::facts(), [
                'zlib_output' => filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN),
                'development' => (bool) config('app.development_mode') || (bool) config('app.debug'),
                'hints' => DeliveryPolicy::earlyHints($env),
                'image_formats' => ImageVariants::formats(),
                'variants_writable' => self::publicFiles() !== null || self::writable($public . ImageVariants::DIR),
                'state_writable' => self::writable(BASE_PATH . 'storage/app'),
                // The brotli copies are written beside the compiled styles and scripts.
                'assets_writable' =>
                    self::writable($public . 'assets/css/cache') && self::writable($public . 'assets/js/cache'),
            ]),
            ...RuntimeAdvisor::advise(RuntimeAdvisor::current()),
            ...(
                $encodedPaths === null
                    ? []
                    : [[
                        'key' => 'ioncube_paths',
                        'severity' => 'notice',
                        'params' => [],
                        'fix' => ['target' => 'php.ini', 'snippet' => $encodedPaths],
                    ]]
            ),
        ];
    }

    /** @return null|array<string, mixed> */
    public static function facts(ServerEnvironment $env, bool $refresh = false): ?array
    {
        if (!$refresh && !DeliveryState::isStale()) {
            return DeliveryState::facts();
        }

        // A single-process built-in server would be asked while it is busy answering this very request.
        if ($env->server === ServerEnvironment::BUILTIN && (int) getenv('PHP_CLI_SERVER_WORKERS') < 2) {
            return DeliveryState::facts();
        }

        $url = (string) config('app.url');
        if ($url === '') {
            return null;
        }

        // Fail closed: without the lock every request, the probe's own too, would start another round of self-requests.
        $lock = DeliveryState::lock();
        if ($lock === null) {
            return DeliveryState::facts();
        }

        try {
            if (!$refresh && !DeliveryState::isStale(fresh: true)) {
                return DeliveryState::facts();
            }

            DeliveryState::saveFacts(['error' => 'running']);
            $public = BASE_PATH . 'public/';

            try {
                $probe = new DeliveryProbe($url, DeliveryPolicy::probeToken());
                $facts = $probe->run();
                $facts['image'] = self::image($probe);
                if (is_array($facts['asset'] ?? null)) {
                    $path = (string) strstr(
                        (string) parse_url((string) $facts['asset']['url'], PHP_URL_PATH),
                        '/assets/',
                    );
                    $facts['asset']['br_copy'] = $path !== '' && is_file($public . ltrim($path, '/') . '.br');
                }
            } catch (Throwable $e) {
                $facts = ['error' => $e::class];
            }

            $facts['private_public'] = self::exposed();
            DeliveryState::saveFacts($facts);

            return DeliveryState::facts();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return null|array<string, mixed> */
    private static function image(DeliveryProbe $probe): ?array
    {
        $files = self::publicFiles();
        if ($files === null) {
            $avif = self::avifFile();

            return $avif === null ? null : $probe->image($avif);
        }

        $name = ImageVariants::DIR . 'delivery-probe.avif';
        $sample = self::avifSample();
        $published = $sample !== null && $files->publish($name, $sample);
        @unlink((string) $sample);
        if (!$published) {
            return null;
        }

        try {
            $image = $probe->storedImage($name, (string) $files->url($name));
        } finally {
            $files->delete($name);
        }

        return $image === null ? null : ['remote' => true] + $image;
    }

    /** @return null|array{folders: string, policy: string} */
    private static function exposed(): ?array
    {
        try {
            $config = (array) config('filesystems');
            $exposed = PrivateExposure::exposed($config, app(StorageManager::class));
        } catch (Throwable) {
            return null;
        }

        return (
            $exposed === []
                ? null
                : [
                    'folders' => PrivateExposure::folders($exposed),
                    'policy' => PrivateExposure::policy((string) ( $config['disks']['s3']['bucket'] ?? '' )),
                ]
        );
    }

    private static function avifSample(): ?string
    {
        if (!in_array('avif', ImageVariants::formats(), true)) {
            return null;
        }
        $file = tempnam(sys_get_temp_dir(), 'flute-avif');
        if ($file !== false && imageavif(imagecreatetruecolor(1, 1), $file)) {
            return $file;
        }
        @unlink((string) $file);

        return null;
    }

    private static function publicFiles(): ?PublicFiles
    {
        try {
            $files = app(PublicFiles::class);
        } catch (Throwable) {
            return null;
        }

        return $files->remote() === null ? null : $files;
    }

    private static function avifFile(): ?string
    {
        $public = BASE_PATH . 'public/';
        $found = glob($public . ImageVariants::DIR . '*.avif') ?: glob($public . 'assets/img/*/*/*.avif') ?: [];

        return $found === [] ? null : substr($found[0], strlen($public));
    }

    private static function writable(string $dir): bool
    {
        while (!is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }

        return is_writable($dir);
    }
}
