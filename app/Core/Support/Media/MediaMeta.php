<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

/**
 * Per-file data kept beside the bytes: alt text, title and focal point. The file name never changes; it is the public URL.
 *
 * ponytail: a JSON file, not a table — the library itself is a directory scan; move both to an entity when uploads get owners.
 */
final class MediaMeta
{
    public const ALT_MAX = 250;

    public const TITLE_MAX = 120;

    private readonly JsonStore $store;

    public function __construct(
        private readonly string $file,
    ) {
        $this->store = new JsonStore($file);
    }

    /** @return array{alt: string, title: string, focus: array{0: float, 1: float}|null} */
    public function get(string $name): array
    {
        $row = $this->all()[$name] ?? [];

        return ['alt' => $row['alt'] ?? '', 'title' => $row['title'] ?? '', 'focus' => $row['focus'] ?? null];
    }

    /**
     * @return array<string, array{alt?: string, title?: string, focus?: array{0: float, 1: float}, source?: string}>
     */
    public function all(): array
    {
        return \Flute\Core\Support\RequestMemo::remember('media.meta', $this->file, fn(): array => $this->read());
    }

    /**
     * @return array<string, array{alt?: string, title?: string, focus?: array{0: float, 1: float}, source?: string}>
     *
     * @mago-ignore analysis:mixed-assignment — decoded JSON; every value is type-checked before use
     */
    private function read(): array
    {
        $out = [];

        foreach ($this->store->read() as $name => $row) {
            if (!is_string($name) || !is_array($row)) {
                continue;
            }

            $clean = [];
            $alt = $row['alt'] ?? null;
            $title = $row['title'] ?? null;

            if (is_string($alt)) {
                $clean['alt'] = $alt;
            }

            if (is_string($title)) {
                $clean['title'] = $title;
            }

            $focus = self::focus($row['focus'] ?? null);

            if ($focus !== null) {
                $clean['focus'] = $focus;
            }

            if (is_string($row['source'] ?? null)) {
                $clean['source'] = $row['source'];
            }

            $out[$name] = $clean;
        }

        return $out;
    }

    /** @return array{alt: string, title: string} what was stored */
    public function set(string $name, string $alt, string $title): array
    {
        $row = [
            'alt' => mb_substr(self::clean($alt), 0, self::ALT_MAX),
            'title' => mb_substr(self::clean($title), 0, self::TITLE_MAX),
        ];

        $this->mutate(static function (array $all) use ($name, $row): array {
            $all[$name] = $row + array_intersect_key($all[$name] ?? [], ['focus' => true, 'source' => true]);

            return self::prune($all, $name);
        });

        return $row;
    }

    /**
     * Focal point in percent from the left and top, kept in view by object-position; null or the exact centre removes it.
     *
     * @return array{0: float, 1: float}|null what was stored
     */
    public function setFocus(string $name, mixed $focus): ?array
    {
        $focus = self::focus($focus);
        $focus = $focus === [50.0, 50.0] ? null : $focus;

        $this->mutate(static function (array $all) use ($name, $focus): array {
            $row = $all[$name] ?? [];
            unset($row['focus']);

            if ($focus !== null) {
                $row['focus'] = $focus;
            }

            $all[$name] = $row;

            return self::prune($all, $name);
        });

        return $focus;
    }

    /** Remembers the hash of the bytes a file was uploaded from (before re-encoding), so the same upload is recognised. */
    public function setSource(string $name, string $hash): void
    {
        $this->mutate(static function (array $all) use ($name, $hash): array {
            $all[$name] = ['source' => $hash] + ( $all[$name] ?? [] );

            return self::prune($all, $name);
        });
    }

    /** @return list<string> files uploaded from bytes with this hash, oldest record first */
    public function bySource(string $hash): array
    {
        return array_keys(array_filter(
            $this->all(),
            static fn(array $row): bool => ( $row['source'] ?? '' ) === $hash,
        ));
    }

    /** `object-position` value of a stored focal point ("30% 70%"), '' when none. */
    public function position(string $name): string
    {
        $focus = $this->get($name)['focus'];

        return $focus === null ? '' : $focus[0] . '% ' . $focus[1] . '%';
    }

    public function forget(string $name): void
    {
        $this->mutate(static function (array $all) use ($name): array {
            unset($all[$name]);

            return $all;
        });
    }

    /** @return array{0: float, 1: float}|null two percentages clamped to 0–100, one decimal */
    private static function focus(mixed $value): ?array
    {
        if (!is_array($value) || !is_numeric($value[0] ?? null) || !is_numeric($value[1] ?? null)) {
            return null;
        }

        return [
            round(min(100.0, max(0.0, (float) $value[0])), 1),
            round(min(100.0, max(0.0, (float) $value[1])), 1),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $all
     * @return array<string, array<string, mixed>>
     */
    private static function prune(array $all, string $name): array
    {
        $row = array_filter($all[$name] ?? [], static fn(mixed $value): bool => $value !== '' && $value !== null);

        if ($row === []) {
            unset($all[$name]);
        } else {
            $all[$name] = $row;
        }

        return $all;
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value)));
    }

    /** @param callable(array<string, array<string, mixed>>): array<string, array<string, mixed>> $change */
    private function mutate(callable $change): void
    {
        try {
            $this->store->write(fn(): array => $change($this->read()));
        } finally {
            \Flute\Core\Support\RequestMemo::forget('media.meta', $this->file);
        }
    }
}
