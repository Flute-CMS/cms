<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Resilience\PublicHost;
use RuntimeException;

/**
 * Installs cosmetic packs (avatar frames, profile effects) into their catalogue. Idempotent: re-installing only adds unseeded images.
 * A remote pack zip passes ModuleArchiveInstaller's zip-bomb check before unpacking.
 */
final class CosmeticPackService
{
    public const TYPE_FRAMES = 'frames';
    public const TYPE_EFFECTS = 'effects';
    public const TYPE_PROFILE_FRAMES = 'profile-frames';

    private const NO_SOURCE = ['repo' => '', 'branch' => 'main', 'path' => ''];

    private const IMAGE_EXT = ['png', 'gif', 'webp', 'apng', 'jpg', 'jpeg', 'svg'];

    /**
     * Built-in packs with their live status (files present on disk + rows seeded). None ships a remote source: the
     * admin names the repository, and the starter profile frames come with the engine.
     *
     * @return list<array{id: string, type: string, rel: string, source: array{repo: string, branch: string, path: string}, default_source: array, status: array, has_token: bool}>
     */
    public function catalog(): array
    {
        $packs = [
            [
                'id' => 'discord-frames',
                'type' => self::TYPE_FRAMES,
                'rel' => 'assets/img/frames/discord',
            ],
            [
                'id' => 'discord-effects',
                'type' => self::TYPE_EFFECTS,
                'rel' => 'assets/img/effects',
            ],
            [
                'id' => 'starter-profile-frames',
                'type' => self::TYPE_PROFILE_FRAMES,
                'rel' => 'assets/img/profile-frames/starter',
            ],
        ];

        $overrides = (array) config('cosmetics.pack_sources', []);
        $tokens = new CosmeticPackTokens();
        $catalog = [];
        foreach ($packs as $pack) {
            $source = self::withOverride(self::NO_SOURCE, $overrides[$pack['id']] ?? null);
            $catalog[] = [
                ...$pack,
                'default_source' => self::NO_SOURCE,
                'source' => $source,
                'status' => $this->status($pack['type'], $pack['rel']),
                'has_token' => $tokens->has($pack['id'], $source['repo']),
            ];
        }

        return $catalog;
    }

    /**
     * @param array{repo: string, branch: string, path: string} $source
     *
     * @return array{repo: string, branch: string, path: string}
     */
    private static function withOverride(array $source, mixed $override): array
    {
        foreach (['repo', 'branch', 'path'] as $key) {
            if (is_array($override) && is_string($override[$key] ?? null)) {
                $source[$key] = $override[$key];
            }
        }

        return $source;
    }

    /** @return array{files: int, seeded: int, installed: bool} */
    public function status(string $type, string $rel): array
    {
        $files = count($this->imageFiles(public_path($rel)));
        $seeded = (int) $this->entity($type)::query()
            ->where('image', 'LIKE', $rel . '/%')
            ->count();

        return ['files' => $files, 'seeded' => $seeded, 'installed' => $seeded > 0];
    }

    /**
     * Sync one built-in pack: pull missing images from its git source into the
     * pack folder, then seed rows for every image not yet in the catalogue. A
     * source failure (repo down, bad URL) is reported, and whatever is already
     * on disk is still seeded. Without a source only the files on disk are seeded.
     *
     * @throws RuntimeException when the pack has neither a source nor files
     *
     * @return array{added: int, skipped: int, total: int, downloaded: int, failed: list<string>, error: ?string}
     */
    public function install(string $packId): array
    {
        $pack = $this->pack($packId);
        $sync = ['copied' => 0, 'kept' => 0, 'failed' => []];
        $error = null;

        if ($pack['source']['repo'] === '' && $pack['status']['files'] === 0) {
            throw new RuntimeException(__('admin-cosmetics.source.invalid_repo'));
        }

        try {
            $sync = ( new CosmeticPackSource() )->sync(
                $pack['source'],
                public_path($pack['rel']),
                ( new CosmeticPackTokens() )->get($packId, $pack['source']['repo']),
            );
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        return (
            $this->seedDirectory($pack['type'], $pack['rel'])
            + [
                'downloaded' => $sync['copied'],
                'failed' => $sync['failed'],
                'error' => $error,
            ]
        );
    }

    /**
     * Store an admin-edited git source for a built-in pack (validated). The token entered for the previous
     * repository is of no use to a new one and is removed.
     */
    public function saveSource(string $packId, array $source): void
    {
        $current = $this->pack($packId)['source'];
        $source = CosmeticPackSource::normalize($source);
        if ($source['repo'] !== $current['repo']) {
            ( new CosmeticPackTokens() )->set($packId, null);
        }
        $this->writeSource($packId, $source);
    }

    /** Set (non-empty) or remove (null/'') the private-repo access token of a pack. */
    public function setToken(string $packId, ?string $token): void
    {
        ( new CosmeticPackTokens() )->set($packId, $token, $this->pack($packId)['source']['repo']);
    }

    /** Drop the admin's source together with the token entered for it. */
    public function resetSource(string $packId): void
    {
        $this->pack($packId);
        ( new CosmeticPackTokens() )->set($packId, null);
        $this->writeSource($packId, null);
    }

    private function writeSource(string $packId, ?array $source): void
    {
        $config = (array) config('cosmetics', []);
        $sources = (array) ( $config['pack_sources'] ?? [] );
        if ($source === null) {
            unset($sources[$packId]);
        } else {
            $sources[$packId] = $source;
        }
        $config['pack_sources'] = $sources;

        config()->set('cosmetics', $config);
        config()->save();
    }

    private function pack(string $packId): array
    {
        foreach ($this->catalog() as $pack) {
            if ($pack['id'] === $packId) {
                return $pack;
            }
        }

        throw new RuntimeException('Unknown cosmetic pack: ' . $packId);
    }

    /**
     * Download a remote zip pack, unpack its images and seed them.
     *
     * @return array{added: int, skipped: int, total: int}
     */
    public function installFromUrl(string $type, string $name, string $url): array
    {
        $type = in_array($type, [self::TYPE_EFFECTS, self::TYPE_PROFILE_FRAMES], true) ? $type : self::TYPE_FRAMES;
        $this->assertUrlAllowed($url);

        // Outside public/: a half-downloaded archive must never be web-reachable.
        $zipPath = tempnam(sys_get_temp_dir(), 'flute-pack-');
        if ($zipPath === false) {
            throw new RuntimeException('Cannot create a temp file.');
        }
        $rel = 'assets/img/' . $type . '/packs/' . $this->slug($name);

        try {
            $source = new CosmeticPackSource();
            // Every hop re-checked and pinned to the checked address, so a rebinding DNS answer cannot reach inside.
            $source->download($url, [], $zipPath);

            if (!( new ModuleArchiveInstaller() )->isValidZipArchive($zipPath)) {
                throw new RuntimeException('Downloaded pack is not a valid archive.');
            }

            $this->ensureDir(public_path($rel));
            // Same filter as git sources: raster only, magic bytes checked, sanitized names.
            $source->extract($zipPath, '', public_path($rel));
        } finally {
            @unlink($zipPath);
        }

        return $this->seedDirectory($type, $rel);
    }

    /** @return array{added: int, skipped: int, total: int} */
    private function seedDirectory(string $type, string $rel): array
    {
        $class = $this->entity($type);
        $added = 0;
        $skipped = 0;

        $seeded = [];
        foreach ($class::query()
            ->where('image', 'LIKE', $rel . '/%')
            ->fetchAll() as $row) {
            $seeded[$row->image] = $row;
        }

        foreach ($this->imageFiles(public_path($rel)) as $file) {
            $relImage = $rel . '/' . $file;
            $meta = $type === self::TYPE_EFFECTS ? $this->effectMeta($rel, $file) : null;

            $existing = $seeded[$relImage] ?? null;
            if ($existing !== null) {
                if (
                    $existing instanceof ProfileEffect
                    && $meta !== null
                    && $this->applyEffectMeta($existing, $meta, $file)
                ) {
                    $existing->saveOrFail();
                }
                $skipped++;

                continue;
            }

            $entity = new $class();
            $entity->name = $meta['name'] ?? $this->humanize($file);
            $entity->image = $relImage;
            if ($entity instanceof ProfileEffect && $meta !== null) {
                $entity->layers = $meta['layers'];
            }
            $entity->active = true;
            if ($entity instanceof AvatarFrame && $type === self::TYPE_PROFILE_FRAMES) {
                $entity->kind = AvatarFrame::KIND_PROFILE;
            }
            $entity->saveOrFail();
            $added++;
        }

        $this->flush($type);

        return ['added' => $added, 'skipped' => $skipped, 'total' => $added + $skipped];
    }

    /**
     * Set one price on every item seeded from a built-in pack.
     *
     * @return int items updated
     */
    public function setPackPrice(string $packId, float $price): int
    {
        foreach ($this->catalog() as $pack) {
            if ($pack['id'] !== $packId) {
                continue;
            }

            $table = $pack['type'] === self::TYPE_EFFECTS ? 'profile_effects' : 'avatar_frames';
            $updated = db()
                ->update($table, ['price' => round(max(0.0, $price), 2)])
                ->where('image', 'LIKE', $pack['rel'] . '/%')
                ->run();

            $this->flush($pack['type']);

            return $updated;
        }

        throw new RuntimeException('Unknown cosmetic pack: ' . $packId);
    }

    /** @return list<string> image file names in the directory (non-recursive) */
    private function imageFiles(string $absDir): array
    {
        if (!is_dir($absDir)) {
            return [];
        }

        $out = [];
        foreach (scandir($absDir) ?: [] as $file) {
            if ($file === '.' || $file === '..' || is_dir($absDir . '/' . $file)) {
                continue;
            }
            if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::IMAGE_EXT, true)) {
                $out[] = $file;
            }
        }

        sort($out);

        return $out;
    }

    /** @return class-string<ProfileEffect|AvatarFrame> */
    private function entity(string $type): string
    {
        return $type === self::TYPE_EFFECTS ? ProfileEffect::class : AvatarFrame::class;
    }

    private function flush(string $type): void
    {
        if ($type === self::TYPE_EFFECTS) {
            ProfileEffectService::flushCache();
        } else {
            AvatarFrameService::flushCache();
        }
    }

    /**
     * `<stem>/effect.json` next to an effect image: display name + validated layers.
     *
     * @return array{name: ?string, layers: list<array<string, bool|int|string>>|null}|null
     */
    private function effectMeta(string $rel, string $file): ?array
    {
        $path = public_path($rel . '/' . pathinfo($file, PATHINFO_FILENAME) . '/' . CosmeticPackSource::MANIFEST);
        if (!is_file($path) || filesize($path) > 65_536) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (!is_array($json)) {
            return null;
        }

        $name = is_string($json['name'] ?? null) ? trim(mb_substr($json['name'], 0, 120)) : '';

        return [
            'name' => $name !== '' ? $name : null,
            'layers' => ProfileEffectLayers::parse($json['layers'] ?? null, $rel),
        ];
    }

    /**
     * Refresh a seeded effect from its manifest: layers always follow the pack,
     * the name only while it is still the auto-generated one (admin renames win).
     */
    private function applyEffectMeta(ProfileEffect $effect, array $meta, string $file): bool
    {
        $changed = false;
        if ($meta['layers'] !== null && $effect->layers !== $meta['layers']) {
            $effect->layers = $meta['layers'];
            $changed = true;
        }
        if ($meta['name'] !== null && $effect->name !== $meta['name'] && $effect->name === $this->humanize($file)) {
            $effect->name = $meta['name'];
            $changed = true;
        }

        return $changed;
    }

    private function humanize(string $file): string
    {
        $name = str_replace(['-', '_'], ' ', pathinfo($file, PATHINFO_FILENAME));

        return ucwords(trim($name)) ?: $file;
    }

    private function slug(string $name): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name) ?? '', '-'));

        return $slug === '' ? 'pack' : $slug;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create directory: ' . $dir);
        }
    }

    /** SSRF guard: only public http(s) hosts, no localhost / private ranges. */
    private function assertUrlAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ( $parts['scheme'] ?? '' ));
        $host = (string) ( $parts['host'] ?? '' );

        if ($scheme !== 'https' || $host === '') {
            throw new RuntimeException('Pack URL must be a public https link.');
        }

        if (PublicHost::resolve($host) === null) {
            throw new RuntimeException('Pack URL resolves to a non-public address.');
        }
    }
}
