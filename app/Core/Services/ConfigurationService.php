<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Events\SettingsSavedEvent;
use Flute\Core\Optimize\ConfigCompiler;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Services\Concerns\ConfigurationService\LoadsConfigFiles;
use Flute\Core\Services\Concerns\ConfigurationService\WritesConfigFiles;
use Illuminate\Support\Arr;
use Throwable;

class ConfigurationService
{
    use LoadsConfigFiles;
    use WritesConfigFiles;

    protected string $configsPath;

    /** @var array<string, mixed> */
    protected array $configuration = [];

    /** @var array<string, mixed> Dotted keys already looked up; emptied by any write. */
    private array $resolved = [];

    /**
     * Top-level config names touched via set() since the last save.
     * save() writes only these files: dumping the whole runtime config to disk
     * bakes dev overlays into base files and serialises object-graph configs
     * (database.php Cycle DTOs) that do not survive a var_export round-trip.
     *
     * @var array<string, true>
     */
    protected array $dirtyNames = [];

    /**
     * Leaf keys changed via set() since the last save, per top-level name. A save
     * re-reads the file under a lock and applies only these, so two concurrent
     * saves of different keys in the same file do not overwrite each other.
     *
     * @var array<string, array<string, true>>
     */
    protected array $dirtyKeys = [];

    /**
     * Module config files registered through loadCustomConfig(), by config name.
     * They are the defaults; only the keys an admin changed are stored under the
     * same name in the config directory and laid over them.
     *
     * @var array<string, string>
     */
    protected array $customPaths = [];

    public function __construct(string $configsPath = '/config')
    {
        $basePath = self::basePath();

        if ($configsPath === '/config') {
            $this->configsPath = $basePath . 'config';
        } else {
            $this->configsPath = rtrim($configsPath, DIRECTORY_SEPARATOR);
        }

        $this->loadConfigurations();
    }

    public function loadCustomConfig(string $path, string $name): void
    {
        $this->customPaths[$name] = $path;
        $this->applyCustomConfig($name, $path);
    }

    private function applyCustomConfig(string $name, string $path): void
    {
        $defaults = require $path;
        $saved = $this->configuration[$name] ?? null;

        $this->put(
            $name,
            is_array($defaults) && is_array($saved) ? ConfigCompiler::deepMerge($defaults, $saved) : $defaults,
        );
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        if (!Arr::has($this->configuration, $key)) {
            return $default;
        }

        return $this->resolved[$key] = Arr::get($this->configuration, $key);
    }

    /**
     * Only the leaves that actually change are marked dirty, so a caller that
     * sets a whole array (`set('app', $wholeApp)`) persists just its edits — not
     * a snapshot of every other key as this request loaded it, which would undo
     * a concurrent save of a sibling key.
     */
    public function set(string $key, mixed $value): void
    {
        $topLevel = explode('.', $key, 2)[0];
        if ($topLevel !== '') {
            $this->dirtyNames[$topLevel] = true;
            foreach (self::changedPaths($key, $this->get($key), $value) as $path) {
                $this->dirtyKeys[$topLevel][$path] = true;
            }
        }

        $this->put($key, $value);
    }

    private function put(string $key, mixed $value): void
    {
        Arr::set($this->configuration, $key, $value);
        $this->resolved = [];
    }

    /**
     * Dotted paths of the leaves that differ between two values. Assoc arrays
     * recurse; scalars, lists and keys containing a dot are leaves.
     *
     * @return list<string>
     */
    private static function changedPaths(string $path, mixed $old, mixed $new): array
    {
        if ($old === $new) {
            return [];
        }

        if (!is_array($old) || !is_array($new) || !self::isMap($old) || !self::isMap($new)) {
            return [$path];
        }

        $paths = [];
        foreach (array_keys($old + $new) as $k) {
            $k = (string) $k;
            if (str_contains($k, '.') || $k === '') {
                return [$path];
            }

            $paths = [...$paths, ...self::changedPaths($path . '.' . $k, $old[$k] ?? null, $new[$k] ?? null)];
        }

        return $paths;
    }

    /** @param array<array-key, mixed> $value */
    private static function isMap(array $value): bool
    {
        return $value !== [] && !array_is_list($value);
    }

    /**
     * Persist config files touched via set() since the last save.
     *
     * Deliberately NOT a full dump of the runtime configuration: the runtime
     * tree also contains merged dev overlays (config-dev/), module defaults
     * registered through loadCustomConfig() and object-graph values (the
     * `database` key holds Cycle DTOs at runtime) — dumping all of that to
     * config/*.php corrupts the install (500 sitewide). A module config gets
     * a file holding the changed keys alone, so its defaults stay the module's.
     */
    public function save(): void
    {
        $this->writeLocked(array_map('strval', array_keys($this->dirtyNames)));

        $this->dirtyNames = [];
        $this->dirtyKeys = [];
    }

    /**
     * Persist the set() changes of a single top-level config name (e.g. `admin`
     * → config/admin.php). The targeted alternative to save() for callers that
     * know exactly which file they changed.
     */
    public function saveOne(string $configName): void
    {
        $this->writeLocked([$configName]);

        unset($this->dirtyNames[$configName], $this->dirtyKeys[$configName]);
    }

    /**
     * @param list<string> $names
     */
    private function writeLocked(array $names): void
    {
        $basePath = self::basePath();

        // ponytail: one lock for all config saves (rare admin action); per-name locks if that ever contends.
        $written = FileLockService::withLock(
            $basePath . 'storage/app/config_save.lock',
            function () use ($names): array {
                $written = [];
                foreach ($names as $configName) {
                    if ($this->persist($configName) !== null) {
                        $written[] = $configName;
                    }
                }

                if ($written !== []) {
                    $this->refreshCompiledCache();
                }

                return $written;
            },
            10.0,
        );

        if ($written === []) {
            return;
        }

        $this->loadConfigurations();

        // Running workers hold the old configuration in memory, whichever process saved: a command or FPM as well.
        WorkerRuntime::restartAll();

        if (!function_exists('events')) {
            return;
        }
        foreach ($written as $name) {
            $keys = array_map('strval', array_keys($this->dirtyKeys[$name] ?? []));
            if ($keys !== []) {
                events()->dispatch(new SettingsSavedEvent($name, $keys), SettingsSavedEvent::NAME);
            }
        }
    }

    private function persist(string $configName): ?string
    {
        if (in_array($configName, ['view', 'cache', 'logging'], true)) {
            return null;
        }

        $configData = $this->get($configName);

        if ($configData === null) {
            return null;
        }

        // Checked on the runtime value: `database` holds Cycle DTOs and must never
        // be rewritten, even though its file re-reads as plain data.
        if (!$this->isPlainData($configData)) {
            $this->reportConfigSaveSkip($configName, 'contains objects/closures that do not survive var_export');

            return null;
        }

        // The name becomes a path: one that could climb out of the config folder is never written.
        if (preg_match('/^[A-Za-z0-9_-]+$/', $configName) !== 1) {
            $this->reportConfigSaveSkip($configName, 'not a plain file name');

            return null;
        }

        $filePath = $this->configFilePath($configName);

        // Start from the file as it is NOW (another request may have saved since
        // this one loaded) and apply only the keys this request changed. Never
        // dump the in-memory copy over an existing file: it is a snapshot from
        // request start and would revert every concurrent save.
        $keys = array_map('strval', array_keys($this->dirtyKeys[$configName] ?? []));
        $custom = isset($this->customPaths[$configName]);
        if (( $custom || is_file($filePath) ) && !in_array($configName, $keys, true)) {
            if ($keys === []) {
                return null;
            }

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($filePath, true);
            }

            try {
                // A module config without a file yet starts empty, not from the module's defaults.
                $onDisk = is_file($filePath) ? ( require $filePath ) : [];
            } catch (Throwable) {
                $onDisk = null;
            }
            if ($custom) {
                // What is stored are differences; the keys of this request are applied to the config they
                // make with the module's defaults, or a key removed from a map could not be told from one never changed.
                $defaults = require $this->customPaths[$configName];
                $onDisk = is_array($onDisk) ? $onDisk : [];
                $onDisk = is_array($defaults) ? ConfigCompiler::deepMerge($defaults, $onDisk) : $onDisk;
            }

            if (is_array($onDisk)) {
                $prefix = strlen($configName) + 1;
                foreach ($keys as $key) {
                    if (Arr::has($this->configuration, $key)) {
                        Arr::set($onDisk, substr($key, $prefix), $this->get($key));
                    } else {
                        Arr::forget($onDisk, substr($key, $prefix));
                    }
                }
                $configData = $onDisk;
            }
        }

        // Whatever the request set, a module config file holds what differs from the module's defaults.
        if ($custom && is_array($configData) && is_array($defaults = require $this->customPaths[$configName])) {
            $configData = self::overrides($defaults, $configData);
        }

        $content = "<?php\n\nreturn " . var_export($configData, true) . ";\n";

        $this->writeConfigFile($filePath, $content);

        return $filePath;
    }

    /**
     * @param array<array-key, mixed> $defaults
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private static function overrides(array $defaults, array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $default = $defaults[$key] ?? null;
            if (is_array($value)) {
                unset($value[ConfigCompiler::WHOLE]);
            }
            if (is_array($value) && is_array($default) && self::isMap($value) && self::isMap($default)) {
                // A key of the default map is gone: merged by keys it would come back, so the map is stored whole.
                $value = array_diff_key($default, $value) === []
                    ? self::overrides($default, $value)
                    : $value + [ConfigCompiler::WHOLE => true];
                if ($value === []) {
                    continue;
                }
            } elseif (array_key_exists($key, $defaults) && $value === $default) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    public function getConfigsPath(): string
    {
        return $this->configsPath;
    }

    public function setConfigsPath(string $configsPath): void
    {
        $this->configsPath = rtrim($configsPath, DIRECTORY_SEPARATOR);

        $this->invalidateCompiledCache();

        $this->loadConfigurations();
    }

    /** Re-reads every config from disk. */
    public function reload(): void
    {
        $this->loadConfigurations();
    }

    /**
     * Re-reads one saved config from its file, for state another process may have just written. A module config, a
     * name this request changed, or one never saved stays as loaded.
     */
    public function refresh(string $name): void
    {
        if (isset($this->customPaths[$name]) || isset($this->dirtyNames[$name])) {
            return;
        }

        $file = $this->configFilePath($name);
        if (!is_file($file)) {
            return;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        try {
            $data = require $file;
        } catch (Throwable $e) {
            $this->reportConfigLoadFailure($file, $e->getMessage());

            return;
        }

        if (is_array($data)) {
            $this->put($name, $data);
        }
    }

    public function toArray(): array
    {
        return $this->configuration;
    }

    protected function loadConfigurations(): void
    {
        $this->forgetCompiledCode();
        $this->configuration = [];

        foreach ($this->getConfigFiles() as $configName => $configFile) {
            $this->put((string) $configName, $configFile);
        }

        foreach ($this->customPaths as $name => $path) {
            $this->applyCustomConfig($name, $path);
        }
    }

    private static function basePath(): string
    {
        return defined('BASE_PATH') ? \BASE_PATH : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
    }
}
