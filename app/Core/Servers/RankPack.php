<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Cycle\Database\Injection\Fragment;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPack;
use Flute\Core\Support\IconPacks\IconPackKind;
use Throwable;

/**
 * A rank set of a game server, read-only: an icon pack of the `ranks` kind
 * plus what only ranks have — point thresholds, the numeric style, its tiers.
 */
final class RankPack
{
    public const DIR = 'public/assets/img/ranks';

    public readonly string $pack;

    /** @var array<string, int>|null */
    private static ?array $usage = null;

    /** @var array<string, list<array{key: string, title: ?string, url: string, min_points: ?int, unranked: bool}>> by language: titles are translated */
    private array $all = [];

    private function __construct(
        private readonly IconPack $icons,
    ) {
        $this->pack = $icons->pack;
    }

    public static function kind(): IconPackKind
    {
        return new IconPackKind(
            key: 'ranks',
            permission: 'admin.servers',
            builtin: ['default', 'faceit'],
            list: 'ranks',
            manifest: RankPackManifest::parse(...),
            allowsNoFiles: static fn(array $manifest): bool => ( $manifest['style'] ?? '' ) === 'numeric',
            usage: static fn(string $pack): int => self::usage()[$pack] ?? 0,
        );
    }

    /**
     * Servers per pack, one grouped read: the pack picker asks for every pack it lists.
     *
     * @return array<string, int>
     */
    private static function usage(): array
    {
        if (self::$usage === null || is_cli()) {
            self::$usage = [];
            foreach (db()
                ->select('ranks', new Fragment('COUNT(*) AS n'))
                ->from('servers')
                ->groupBy('ranks')
                ->fetchAll() as $row) {
                self::$usage[(string) $row['ranks']] = (int) $row['n'];
            }
        }

        return self::$usage;
    }

    public static function find(string $pack): ?self
    {
        try {
            $icons = app(IconPacks::class)->find(self::kind(), $pack);
        } catch (Throwable) {
            // Ranks are drawn in every player list: without the container the set is "files only".
            return null;
        }

        return $icons === null ? null : new self($icons);
    }

    public static function of(IconPack $icons): self
    {
        return new self($icons);
    }

    /** Call after the set's files change. */
    public static function forget(string $pack): void
    {
        app(IconPacks::class)->forget(self::kind(), $pack);
    }

    public function hasManifest(): bool
    {
        return $this->icons->manifest !== null;
    }

    public function name(): string
    {
        return $this->icons->name();
    }

    /** `images` or `numeric` (no files: the rank is drawn as a number in its tier's colour). */
    public function style(): string
    {
        return $this->icons->manifest['style'] ?? 'images';
    }

    public function title(string|int $key): ?string
    {
        return $this->icons->title($key);
    }

    /** Address of the rank's image; empty for a rank the set does not have (and for a numeric set). */
    public function url(string|int $key): string
    {
        return $this->icons->url($key);
    }

    /** Key of the highest rank whose `min_points` the points reach; null without thresholds. */
    public function rankFor(int $points): ?string
    {
        $found = null;

        foreach ($this->icons->manifest['ranks'] ?? [] as $rank) {
            if ($rank['min_points'] !== null && $points >= $rank['min_points']) {
                $found = $rank['key'];
            }
        }

        return $found;
    }

    /** Colour (`#rrggbb`) of the tier a numeric rank falls into. */
    public function tier(string|int $key): ?string
    {
        if (!is_numeric($key)) {
            return null;
        }

        foreach ($this->tiers() as $tier) {
            if ((int) $key >= $tier['from'] && (int) $key <= $tier['to']) {
                return $tier['color'];
            }
        }

        return null;
    }

    /** @return list<array{from: int, to: int, color: string}> */
    public function tiers(): array
    {
        return $this->icons->manifest['tiers'] ?? [];
    }

    /** @return list<array{key: string, title: ?string, url: string, min_points: ?int, unranked: bool}> */
    public function all(): array
    {
        // Asked for every player of a list that shows ranks; the set does not change once read.
        return $this->all[(string) app()->getLang()] ??= array_map(
            fn(array $rank): array => $rank
            + [
                'min_points' => $this->icons->item($rank['key'])['min_points'] ?? null,
                'unranked' => (bool) ( $this->icons->item($rank['key'])['unranked'] ?? false ),
            ],
            $this->icons->all(),
        );
    }
}
