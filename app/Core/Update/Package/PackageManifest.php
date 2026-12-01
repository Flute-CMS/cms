<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

use Composer\Semver\VersionParser;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use InvalidArgumentException;
use JsonException;
use stdClass;
use Throwable;

/**
 * `flute-release.json` of a module or theme package, validated; the archive holds the files under `<key>/`.
 * Paths are relative to that folder.
 */
final class PackageManifest
{
    public const TYPES = ['module', 'theme'];

    /**
     * @param array{flute: string, php: string, modules: array<string, string>} $requires
     * @param array<string, string> $files path => sha256
     * @param list<string> $migrations
     */
    private function __construct(
        public readonly int $format,
        public readonly string $type,
        public readonly string $slug,
        public readonly string $key,
        public readonly string $version,
        public readonly string $channel,
        public readonly array $requires,
        public readonly array $files,
        public readonly array $migrations,
        public readonly bool $ionCube,
        private readonly string $canonicalJson,
    ) {
    }

    /** @throws InvalidReleaseManifestException */
    public static function fromJson(string $json): self
    {
        try {
            $tree = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidReleaseManifestException('The manifest is not valid JSON.', 0, $e);
        }

        if (!$tree instanceof stdClass) {
            throw new InvalidReleaseManifestException('The manifest is not a JSON object.');
        }

        return self::build($tree);
    }

    /**
     * Maps that may be empty (`requires.modules`) must be `stdClass` here to stay `{}`.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidReleaseManifestException
     */
    public static function fromArray(array $data): self
    {
        return self::fromJson(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    public function canonicalJson(): string
    {
        return $this->canonicalJson;
    }

    public function sha256(): string
    {
        return hash('sha256', $this->canonicalJson);
    }

    private static function build(stdClass $tree): self
    {
        /** @var array<string, mixed> $data */
        $data = json_decode(json_encode($tree, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);

        if (( $data['format'] ?? null ) !== 1) {
            throw new InvalidReleaseManifestException('Unknown manifest format.');
        }

        if (!in_array($data['type'] ?? null, self::TYPES, true)) {
            throw new InvalidReleaseManifestException('Unknown package type.');
        }

        $files = self::files($tree->files ?? null, $data['files'] ?? null);

        try {
            $canonical = CanonicalJson::encode($tree);
        } catch (InvalidArgumentException $e) {
            throw new InvalidReleaseManifestException($e->getMessage(), 0, $e);
        }

        return new self(
            1,
            $data['type'],
            self::slug($data['slug'] ?? null, 'slug'),
            self::key($data['key'] ?? null),
            self::version($data['version'] ?? null),
            self::channel($data['channel'] ?? null),
            self::requires($tree->requires ?? null, $data['requires'] ?? null),
            $files,
            self::migrations($data['migrations'] ?? null, $files),
            ( $data['encryption']['encoder'] ?? null ) === 'ioncube',
            $canonical,
        );
    }

    private static function slug(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/^[a-z][a-z0-9_]*$/', $value)) {
            throw new InvalidReleaseManifestException("Field {$field} is not a package slug.");
        }

        return $value;
    }

    private static function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $value)) {
            throw new InvalidReleaseManifestException('Field key is not a folder name.');
        }

        return $value;
    }

    private static function version(mixed $value): string
    {
        if (!is_string($value) || !preg_match(ReleaseManifest::SEMVER, $value)) {
            throw new InvalidReleaseManifestException('Field version is not a semantic version.');
        }

        return $value;
    }

    private static function channel(mixed $value): string
    {
        if (!in_array($value, ReleaseManifest::CHANNELS, true)) {
            throw new InvalidReleaseManifestException('Unknown release channel.');
        }

        return $value;
    }

    /** @return array{flute: string, php: string, modules: array<string, string>} */
    private static function requires(mixed $node, mixed $value): array
    {
        if (!$node instanceof stdClass || !is_array($value) || !( $node->modules ?? null ) instanceof stdClass) {
            throw new InvalidReleaseManifestException('Field requires needs flute, php and a modules object.');
        }

        $modules = [];
        foreach ((array) ( $value['modules'] ?? [] ) as $slug => $constraint) {
            $modules[self::slug((string) $slug, 'requires.modules')] = self::constraint(
                $constraint,
                "requires.modules.{$slug}",
            );
        }

        return [
            'flute' => self::constraint($value['flute'] ?? null, 'requires.flute'),
            'php' => self::constraint($value['php'] ?? null, 'requires.php'),
            'modules' => $modules,
        ];
    }

    private static function constraint(mixed $value, string $field): string
    {
        try {
            if (!is_string($value) || trim($value) === '') {
                throw new InvalidReleaseManifestException("Field {$field} is not a version constraint.");
            }

            ( new VersionParser() )->parseConstraints($value);
        } catch (Throwable $e) {
            throw new InvalidReleaseManifestException("Field {$field} is not a version constraint.", 0, $e);
        }

        return $value;
    }

    /** @return array<string, string> */
    private static function files(mixed $node, mixed $value): array
    {
        if (!$node instanceof stdClass || !is_array($value) || $value === []) {
            throw new InvalidReleaseManifestException('Field files is not a non-empty path map.');
        }

        $files = [];
        foreach ($value as $path => $sha) {
            $path = (string) $path;
            if (!OwnedPaths::isSafe($path)) {
                throw new InvalidReleaseManifestException('The manifest lists a path outside the package.');
            }

            if (!is_string($sha) || !preg_match('/^[0-9a-f]{64}$/', $sha)) {
                throw new InvalidReleaseManifestException("The manifest lists a bad hash for {$path}");
            }

            $files[$path] = $sha;
        }

        return $files;
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<string>
     */
    private static function migrations(mixed $value, array $files): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidReleaseManifestException('Field migrations is not a list.');
        }

        foreach ($value as $path) {
            if (
                !is_string($path)
                || !isset($files[$path])
                || !preg_match('#^database/migrations/[^/]+\.php$#', $path)
            ) {
                throw new InvalidReleaseManifestException('The manifest lists a migration that is not a package file.');
            }
        }

        return $value;
    }
}
