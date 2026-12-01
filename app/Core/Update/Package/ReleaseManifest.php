<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

use Composer\Semver\VersionParser;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use InvalidArgumentException;
use JsonException;
use stdClass;
use Throwable;

/** `flute-release.json` of a core release, validated; its hash is what the release signature covers. */
final class ReleaseManifest
{
    public const FILE = 'flute-release.json';

    public const CHANNELS = ['stable', 'beta'];

    public const SEMVER = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*)?$/';

    /**
     * @param list<string> $extensions
     * @param array{dirs: list<string>, trees: list<string>, files: list<string>, data: list<string>, seed_if_absent: list<string>} $owned
     * @param array<string, string> $files path => sha256
     * @param list<string> $migrations
     */
    private function __construct(
        public readonly int $format,
        public readonly string $version,
        public readonly string $channel,
        public readonly string $minFrom,
        public readonly string $php,
        public readonly array $extensions,
        public readonly array $owned,
        public readonly array $files,
        public readonly array $migrations,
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
     * @param array<string, mixed> $data
     *
     * @throws InvalidReleaseManifestException
     */
    public static function fromArray(array $data): self
    {
        return self::fromJson(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    /** Keys sorted by bytes at every depth, lists in order, no whitespace: the same bytes from any serializer. */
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

        $owned = self::owned($data['owned'] ?? null);

        return new self(
            1,
            self::semver($data['version'] ?? null, 'version'),
            self::channel($data['channel'] ?? null),
            self::semver($data['min_from'] ?? null, 'min_from'),
            self::php($data['php'] ?? null),
            self::extensions($data['extensions'] ?? null),
            $owned,
            self::files($data['files'] ?? null, $owned),
            self::migrations($data['migrations'] ?? null, $owned),
            self::canonical($tree),
        );
    }

    private static function canonical(stdClass $tree): string
    {
        try {
            return CanonicalJson::encode($tree);
        } catch (InvalidArgumentException $e) {
            throw new InvalidReleaseManifestException($e->getMessage(), 0, $e);
        }
    }

    private static function semver(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match(self::SEMVER, $value)) {
            throw new InvalidReleaseManifestException("Field {$field} is not a semantic version.");
        }

        return $value;
    }

    private static function channel(mixed $value): string
    {
        if (!in_array($value, self::CHANNELS, true)) {
            throw new InvalidReleaseManifestException('Unknown release channel.');
        }

        return $value;
    }

    private static function php(mixed $value): string
    {
        try {
            if (!is_string($value) || $value === '') {
                throw new InvalidReleaseManifestException('Field php is not a version constraint.');
            }

            ( new VersionParser() )->parseConstraints($value);
        } catch (Throwable $e) {
            throw new InvalidReleaseManifestException('Field php is not a version constraint.', 0, $e);
        }

        return $value;
    }

    /** @return list<string> */
    private static function extensions(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidReleaseManifestException('Field extensions is not a list.');
        }

        foreach ($value as $extension) {
            if (!is_string($extension) || !preg_match('/^[a-z0-9_]+$/', $extension)) {
                throw new InvalidReleaseManifestException('Field extensions holds a bad name.');
            }
        }

        return $value;
    }

    /** @return array{dirs: list<string>, trees: list<string>, files: list<string>, data: list<string>, seed_if_absent: list<string>} */
    private static function owned(mixed $value): array
    {
        if (!is_array($value)) {
            throw new InvalidReleaseManifestException('Field owned is missing.');
        }

        $owned = [];
        foreach (OwnedPaths::KINDS as $kind) {
            $paths = $value[$kind] ?? null;
            if (!is_array($paths) || !array_is_list($paths)) {
                throw new InvalidReleaseManifestException("Field owned.{$kind} is not a list.");
            }

            foreach ($paths as $path) {
                if (!is_string($path) || !OwnedPaths::mayOwn($kind, $path)) {
                    throw new InvalidReleaseManifestException("A release may not own {$kind} entry {$path}");
                }
            }

            $owned[$kind] = $paths;
        }

        return $owned;
    }

    /**
     * @param array<string, list<string>> $owned
     *
     * @return array<string, string>
     */
    private static function files(mixed $value, array $owned): array
    {
        if (!is_array($value) || $value !== [] && array_is_list($value)) {
            throw new InvalidReleaseManifestException('Field files is not a path map.');
        }

        $files = [];
        foreach ($value as $path => $sha) {
            if (!OwnedPaths::isOwned((string) $path, $owned)) {
                throw new InvalidReleaseManifestException(
                    "The manifest lists a file the release does not own: {$path}",
                );
            }

            if (!is_string($sha) || !preg_match('/^[0-9a-f]{64}$/', $sha)) {
                throw new InvalidReleaseManifestException("The manifest lists a bad hash for {$path}");
            }

            $files[(string) $path] = $sha;
        }

        return $files;
    }

    /**
     * @param array<string, list<string>> $owned
     *
     * @return list<string>
     */
    private static function migrations(mixed $value, array $owned): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidReleaseManifestException('Field migrations is not a list.');
        }

        foreach ($value as $path) {
            if (!is_string($path) || !OwnedPaths::isOwned($path, $owned)) {
                throw new InvalidReleaseManifestException('The manifest lists a migration the release does not own.');
            }
        }

        return $value;
    }
}
