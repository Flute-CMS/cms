<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use DateTimeImmutable;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Nette\Utils\Json;
use Nette\Utils\JsonException;

class ModuleInformation
{
    public string $key;

    public string $name;

    public string $description;

    public ?string $installedVersion = null;

    public bool $requiresIonCube = false;

    public string $version;

    /** @var list<string> */
    public array $authors;

    public string $url;

    public array $providers;

    /**
     * module.json "dependencies": flute, php, modules, theme, extensions and composer are checked.
     * module.json "suggests" lists modules that are never checked, only booted first when present.
     */
    public array $dependencies;

    /**
     * Declarative permissions from module.json, each `{name, desc?, group?, implies?, sensitive?}` cast to an array.
     *
     * @var list<array<string, mixed>>
     */
    public array $permissions = [];

    /**
     * Legacy `builder` block from module.json: nothing reads it; kept so third-party files still load.
     *
     * @var array<string, mixed>
     */
    public array $builder = [];

    /**
     * Admin settings page (`settings` in module.json); anything not under /admin/ is ignored.
     */
    public string $settings = '';

    /**
     * Module category from module.json; free-form, '' when not declared.
     */
    public string $category = '';

    /**
     * Site-menu items from module.json: `auth` (signed-in only), `when` (setting that must be on), `titleKey` (setting holding the label).
     *
     * @var list<array{title: string, url: string, icon: ?string, auth: bool, when: ?string, titleKey: ?string}>
     */
    public array $menu = [];

    public ?DateTimeImmutable $createdAt = null;

    public string $status = ModuleManager::NOTINSTALLED;

    /** Switched on by the owner but left off for this request: no licence for it, or for a module it requires. */
    public bool $licenceWithheld = false;

    /**
     * @param string $moduleJSON JSON string with module information.
     * @param string $key Key to identify the module.
     * @throws JsonException
     */
    public function __construct(string $moduleJSON, string $key)
    {
        $this->key = $key;

        $this->loadModuleJson($moduleJSON);
    }

    public static function fromPath(string $path, string $key): self
    {
        $module = new self(ModuleFinder::getModuleJson($path), $key);
        $module->requiresIonCube = is_file(dirname($path) . '/' . PackageRuntime::IONCUBE_MARKER);

        return $module;
    }

    public function assertRuntime(): void
    {
        if ($this->requiresIonCube) {
            PackageRuntime::current()->assertIonCube();
        }
    }

    /**
     * @param string $moduleJSON JSON string with module information.
     * @throws JsonException
     */
    protected function loadModuleJson(string $moduleJSON): void
    {
        $file = Json::decode($moduleJSON);

        if (!is_scalar($file->name ?? null) || trim((string) $file->name) === '') {
            throw new \RuntimeException("module.json of {$this->key} has no \"name\"");
        }

        $this->name = (string) $file->name;
        $this->description = is_scalar($file->description ?? null) ? (string) $file->description : '';
        $this->version = is_scalar($file->version ?? null) ? (string) $file->version : '1.0.0';
        // 1.x and composer-style manifests list authors as {"name": …} objects.
        $this->authors = array_values(array_filter(
            array_map(
                static fn(mixed $author): ?string => match (true) {
                    is_scalar($author) => (string) $author,
                    is_object($author) && is_scalar($author->name ?? null) => (string) $author->name,
                    default => null,
                },
                (array) ( $file->authors ?? [] ),
            ),
            static fn(?string $author): bool => $author !== null && $author !== '',
        ));
        $this->url = is_scalar($file->url ?? null) ? (string) $file->url : '';
        $this->providers = isset($file->providers) ? (array) $file->providers : [];
        $this->dependencies = isset($file->dependencies) ? (array) $file->dependencies : [];
        $this->permissions = $this->normalizePermissions($file->permissions ?? null);
        $this->builder = $this->normalizeBuilderBlock($file->builder ?? null);

        $declared = $file->menu ?? [];
        $this->menu = array_values(array_filter(array_map(
            $this->menuItem(...),
            is_array($declared) ? $declared : [$declared],
        )));

        $this->category = is_string($file->category ?? null) ? strtolower(trim($file->category)) : '';

        $settings = is_string($file->settings ?? null) ? trim($file->settings) : '';
        $this->settings = preg_match('#^/admin/[\w\-/]*$#', $settings) === 1 ? $settings : '';
    }

    /**
     * Normalizes a `builder` block to nested arrays; empty on absent or malformed input, so index reads are safe.
     * @return array<string, mixed>
     */
    protected function normalizeBuilderBlock(mixed $builder): array
    {
        if ($builder === null) {
            return [];
        }

        $normalized = $this->jsonToArray($builder);

        return is_array($normalized) ? $normalized : [];
    }

    protected function jsonToArray(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->jsonToArray($v);
            }

            return $out;
        }

        return $value;
    }

    /**
     * Declarations are cast from stdClass, as module.json decodes to it.
     *
     * @return list<array<string, mixed>>
     */
    protected function normalizePermissions(mixed $permissions): array
    {
        if ($permissions === null) {
            return [];
        }

        $declarations = [];

        foreach ((array) $permissions as $permission) {
            $declaration = (array) $permission;

            if (!isset($declaration['name']) || trim((string) $declaration['name']) === '') {
                continue;
            }

            if (isset($declaration['implies'])) {
                // Drop non-scalars: a nested object under `implies` would fatal in PermissionRegistry.
                $declaration['implies'] = array_values(array_filter((array) $declaration['implies'], static fn(mixed $child): bool => is_scalar(
                    $child,
                )));
            }

            $declarations[] = $declaration;
        }

        return $declarations;
    }

    public function needsAdaptation(): bool
    {
        return ( new ModuleCompatibilityChecker() )->targetsFlute1($this->dependencies['flute'] ?? null);
    }

    public function title(): string
    {
        foreach (['title', 'name', 'menu'] as $leaf) {
            $key = strtolower($this->key) . '.' . $leaf;
            $text = __($key);
            if ($text !== $key) {
                return $text;
            }
        }

        $menu = (string) ( $this->menu[0]['title'] ?? '' );

        return $menu !== '' && __($menu) !== $menu ? __($menu) : $this->name;
    }

    /** A copy cached before `menu` became a list holds the single item itself. */
    public function __wakeup(): void
    {
        if ($this->menu !== [] && !array_is_list($this->menu)) {
            $this->menu = [$this->menu];
        }
    }

    /**
     * @return null|array{title: string, url: string, icon: ?string, auth: bool, when: ?string, titleKey: ?string}
     */
    private function menuItem(mixed $declared): ?array
    {
        $menu = (array) $declared;
        $text = static fn(string $name): string => is_string($menu[$name] ?? null) ? trim($menu[$name]) : '';

        if ($text('title') === '' || !str_starts_with($text('url'), '/')) {
            return null;
        }

        return [
            'title' => $text('title'),
            'url' => $text('url'),
            'icon' => $text('icon') ?: null,
            'auth' => ( $menu['auth'] ?? false ) === true,
            'when' => $text('when') ?: null,
            'titleKey' => $text('titleKey') ?: null,
        ];
    }
}
