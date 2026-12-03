<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Flute\Core\Cache\CacheKeys;

/**
 * What visitors see: one SELECT per request at most, zero on a cache hit.
 * SitePublisher drops the cache entry after every publish.
 */
final class PublishedSite implements SiteSnapshot
{
    public const TTL = 3600;

    /** @var array{revision: string, layers: array<string, array|string>}|null */
    private ?array $data = null;

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly bool $cache = true,
    ) {
    }

    public function layer(string $layer): array|string
    {
        return $this->load()['layers'][$layer] ?? SiteLayers::blank($layer);
    }

    public function revision(): string
    {
        return $this->load()['revision'];
    }

    /** @return array{revision: string, layers: array<string, array|string>} */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $data = $this->fetch();
        $layers = [];

        foreach (SiteLayers::LAYERS as $layer) {
            $layers[$layer] = self::value($data['layers'][$layer] ?? null, $layer);
        }

        return $this->data = [
            'revision' => is_string($data['revision'] ?? null) ? $data['revision'] : '',
            'layers' => $layers,
        ];
    }

    /** @mago-ignore analysis:mixed-method-access,mixed-assignment */
    private function fetch(): array
    {
        try {
            $data = $this->cache
                ? cache()->callback(CacheKeys::STUDIO_SITE_PUBLISHED, $this->layers->published(...), self::TTL)
                : $this->layers->published();
        } catch (\Throwable $e) {
            // A public page must render even before the migration ran.
            logs()->warning('Studio: published site unavailable — ' . $e->getMessage());

            return [];
        }

        return is_array($data) ? $data : [];
    }

    private static function value(mixed $value, string $layer): array|string
    {
        return is_array($value) || is_string($value) ? $value : SiteLayers::blank($layer);
    }
}
