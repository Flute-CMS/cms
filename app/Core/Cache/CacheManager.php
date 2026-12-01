<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Flute\Core\Cache\Adapters\ApcuAdapterCacheDriver;
use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\Cache\Adapters\FileSystemAdapterCacheDriver;
use Flute\Core\Cache\Adapters\MemcachedAdapterCacheDriver;
use Flute\Core\Cache\Adapters\RedisAdapterCacheDriver;
use Flute\Core\Support\ProjectPath;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Class for creating cache driver instances based on configuration
 */
class CacheManager
{
    protected ?AbstractCacheDriver $adapter = null;

    protected LoggerInterface $logger;

    /** @var array<string, class-string<AbstractCacheDriver>> */
    protected array $driverMap = [
        'file' => FileSystemAdapterCacheDriver::class,
        'memcached' => MemcachedAdapterCacheDriver::class,
        'redis' => RedisAdapterCacheDriver::class,
        'apcu' => ApcuAdapterCacheDriver::class,
        'array' => ArrayAdapterCacheDriver::class,
    ];

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function create(array $config): AbstractCacheDriver
    {
        $config = $this->applyEpochNamespace($config);

        // Default driver is 'file' here, in config/cache.php and in the fallback below: 'array' silently disabled persistence.
        $driver = $config['driver'] ?? 'file';

        if (!isset($this->driverMap[$driver])) {
            $this->logger->warning("Unsupported cache driver: {$driver}. Falling back to 'file' driver.");
            $driver = 'file';
        }

        $adapterClass = $this->driverMap[$driver];

        // It did not answer moments ago: files at once, without another connect attempt (and log line) per request.
        if ($driver !== 'file' && BackendDown::recently($driver, (string) ( $config['directory'] ?? '' ))) {
            return $this->adapter = new FileSystemAdapterCacheDriver($config, $this->logger);
        }

        try {
            $this->adapter = new $adapterClass($config, $this->logger);
        } catch (\Throwable $e) {
            if ($driver === 'file') {
                throw $e;
            }

            // Fail-open: an unreachable Redis/memcached must not 500 the whole
            // site — degrade to the file cache and let ops fix the backend.
            $this->logger->error("Cache driver '{$driver}' unavailable, falling back to 'file': " . $e->getMessage());
            BackendDown::mark($driver, (string) ( $config['directory'] ?? '' ));
            $this->adapter = new FileSystemAdapterCacheDriver($config, $this->logger);
        }

        return $this->adapter;
    }

    /**
     * @throws RuntimeException
     */
    public function getAdapter(): AbstractCacheDriver
    {
        if ($this->adapter === null) {
            throw new RuntimeException('Cache adapter has not been created yet.');
        }

        return $this->adapter;
    }

    private function applyEpochNamespace(array $config): array
    {
        $epoch = $this->readEpoch();

        $base = (string) ( $config['namespace'] ?? '' );
        $base = preg_replace('/\\.e\\d+$/', '', $base) ?: '';
        $base = trim((string) $base, '.');

        $config['namespace'] = $base === '' ? 'e' . $epoch : $base . '.e' . $epoch;

        return $config;
    }

    private static ?int $epochCache = null;

    /**
     * A run with its own CACHE_DIRECTORY (tests, a stand) keeps its own epoch beside that directory,
     * so bumping it never invalidates the site's cache, and the other way round.
     */
    public static function epochPath(): string
    {
        $own = ProjectPath::resolve(getenv('CACHE_DIRECTORY') ?: 'storage/app/cache');

        return $own !== ProjectPath::resolve('storage/app/cache')
            ? $own . '.epoch'
            : ProjectPath::resolve('storage/app/cache_epoch');
    }

    private function readEpoch(): int
    {
        if (isset($GLOBALS['flute_cache_epoch']) && is_int($GLOBALS['flute_cache_epoch'])) {
            self::$epochCache = $GLOBALS['flute_cache_epoch'];

            return self::$epochCache;
        }

        if (self::$epochCache !== null) {
            return self::$epochCache;
        }

        $epochFile = self::epochPath();

        $content = @file_get_contents($epochFile);
        if (!is_string($content) || $content === '') {
            self::$epochCache = 0;

            return 0;
        }

        self::$epochCache = (int) trim($content);

        return self::$epochCache;
    }
}
