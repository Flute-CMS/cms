<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the data collectors once the response is ready and stores the resulting Profile.
 *
 * Dev-only: record() is a no-op unless is_debug() is true. A broken collector never breaks the response.
 */
final class Profiler
{
    /** @var array<int,class-string<DataCollectorInterface>> */
    private array $registry;

    private FileProfilerStorage $storage;

    private static ?self $instance = null;

    /**
     * @param array<int,class-string<DataCollectorInterface>>|null $registry
     */
    public function __construct(?array $registry = null, ?FileProfilerStorage $storage = null)
    {
        $this->registry = $registry ?? self::loadRegistry();
        $this->storage = $storage ?? new FileProfilerStorage();
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * Dev-gated entry point, once per request: collects, stores and returns the Profile, or null when disabled.
     */
    public static function record(Request $request, Response $response): ?Profile
    {
        if (!function_exists('is_debug') || !is_debug()) {
            return null;
        }

        try {
            $profiler = self::instance();
            $profile = $profiler->collect($request, $response);
            $profiler->storage->write($profile);

            // Dev responses advertise their token so the indicator can deep-link sub-requests.
            $response->headers->set('X-Debug-Token', $profile->getToken());
            $response->headers->set('X-Debug-Token-Link', '/_profiler/' . $profile->getToken());

            // What the dev indicator charts for each captured sub-request without a round trip.
            $summary = ProfileSummary::of($profile);
            $response->headers->set('X-Debug-Time', (string) $summary['ms']);
            $response->headers->set('X-Debug-Issues', (string) count($summary['issues']));
            $response->headers->set('X-Debug-Level', $summary['level']);

            return $profile;
        } catch (\Throwable) {
            return null;
        }
    }

    public function collect(Request $request, Response $response): Profile
    {
        $token = self::newToken();
        $data = [];

        foreach ($this->registry as $class) {
            $collector = $this->make($class);
            if ($collector === null) {
                continue;
            }

            try {
                $collector->collect($request, $response);
                $data[$collector->getName()] = $collector->getData();
            } catch (\Throwable) {
                $data[$collector->getName()] = [];
            }
        }

        return new Profile(
            $token,
            $request->getMethod(),
            $request->getRequestUri(),
            $response->getStatusCode(),
            time(),
            (string) ( $request->getClientIp() ?? '' ),
            $data,
        );
    }

    /**
     * Rebuild the collector list from a stored Profile, so a past request renders through the same panel code.
     *
     * @return array<int,DataCollectorInterface>
     */
    public function collectorsFromProfile(Profile $profile): array
    {
        $out = [];
        foreach ($this->registry as $class) {
            $collector = $this->make($class);
            if ($collector === null) {
                continue;
            }

            if ($collector instanceof AbstractDataCollector && $profile->hasCollector($collector->getName())) {
                $collector->hydrate($profile->getCollectorData($collector->getName()));
            }

            $out[] = $collector;
        }

        return $out;
    }

    public function getStorage(): FileProfilerStorage
    {
        return $this->storage;
    }

    /** @return array<int,class-string<DataCollectorInterface>> */
    public function getRegistry(): array
    {
        return $this->registry;
    }

    /**
     * @param class-string $class
     */
    private function make(string $class): ?DataCollectorInterface
    {
        if (!class_exists($class)) {
            return null;
        }

        try {
            $obj = new $class();

            return $obj instanceof DataCollectorInterface ? $obj : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(5));
    }

    /** @return array<int,class-string<DataCollectorInterface>> */
    private static function loadRegistry(): array
    {
        $file = __DIR__ . '/collectors.php';
        if (!is_file($file)) {
            return [];
        }

        $list = require $file;
        $collectors = [];

        foreach (is_array($list) ? $list : [] as $class) {
            if (is_string($class) && is_subclass_of($class, DataCollectorInterface::class)) {
                $collectors[] = $class;
            }
        }

        return $collectors;
    }
}
