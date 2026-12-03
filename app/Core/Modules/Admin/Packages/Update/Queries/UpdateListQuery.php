<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Queries;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Core\App;
use Flute\Core\Markdown\HtmlSanitizer;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\Services\EntitlementsService;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Update\Services\UpdateService;
use Throwable;

/**
 * Read model for the Update Center: the inventory of the active channel, flattened into rows.
 */
final class UpdateListQuery
{
    public const PLATFORM_CHECK = 'platform.update_check';

    public const PENDING = 'admin.updates.pending';

    /** Default reading order: the engine first, then modules, then themes. */
    private const TYPE_ORDER = ['cms' => 0, 'module' => 1, 'theme' => 2];

    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly UpdateService $service,
    ) {
    }

    /**
     * Every available update, unfiltered and in reading order.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->rows === null) {
            $this->rows = $this->sortForReading($this->collect());
            cache()->set(self::PENDING, count($this->rows), 86400);
        }

        return $this->rows;
    }

    /**
     * One row by its composite id (`cms`, `module:<key>`, `theme:<key>`).
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $row) {
            if (( $row['id'] ?? '' ) === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collect(): array
    {
        $updates = $this->service->getAvailableUpdates();
        $current = App::VERSION;
        $activated = app(PlatformInstallationStore::class)->isActivated();
        $entitlements = $activated ? app(EntitlementsService::class) : null;
        $rows = [];

        $cms = $updates['cms'] ?? null;
        if (is_array($cms) && !empty($cms)) {
            $rows[] = $this->row([
                'id' => 'cms',
                'type' => 'cms',
                'targetId' => 'cms',
                'name' => 'Flute CMS',
                'icon' => 'sl.linear.box',
                'current' => (string) ( $cms['current_version'] ?? $current ),
            ], $cms);
        }

        return (
            $activated
                ? [...$rows, ...$this->platformModules($entitlements), ...$this->platformThemes($entitlements)]
                : $rows
        );
    }

    /**
     * The platform compares versions of modules only: a theme's newer version is read from its catalogue row.
     *
     * @return list<array<string, mixed>>
     */
    private function platformThemes(?EntitlementsService $entitlements): array
    {
        $rows = [];

        foreach (( new MarketplaceCatalog() )->themes() as $theme) {
            if (empty($theme['needsUpdate'])) {
                continue;
            }

            $slug = (string) $theme['slug'];
            $rows[] = $this->row([
                'id' => 'theme:' . $slug,
                'type' => 'theme',
                'targetId' => $slug,
                'name' => (string) $theme['name'],
                'icon' => 'sl.linear.paint-roller',
                'current' => (string) ( $theme['installedVersion'] ?? '' ),
                'updates_blocked' => $entitlements !== null && $entitlements->isUpdatesExpired($slug),
                'entitlement_status' => $entitlements?->statusOf($slug),
            ], ['version' => (string) $theme['version']]);
        }

        return $rows;
    }

    /**
     * The platform compares versions of modules itself.
     *
     * @return list<array<string, mixed>>
     */
    private function platformModules(?EntitlementsService $entitlements): array
    {
        try {
            // Read on every render of the update center: a remote round trip is kept for a few minutes.
            $check = cache()->callback(
                self::PLATFORM_CHECK,
                function (): array {
                    $check = app(PlatformUpdaterService::class)->check();
                    $this->service->rememberCheck(true);

                    return $check;
                },
                300,
            );
        } catch (Throwable $e) {
            $this->service->rememberCheck(false, $e->getMessage());
            cache()->set(self::PLATFORM_CHECK, [], 60);

            return [];
        }

        $names = [];
        foreach (app(ModuleManager::class)->getModules() as $module) {
            if ($module->status === ModuleManager::NOTINSTALLED) {
                continue;
            }

            $names[strtolower((string) $module->key)] = $module->title();
        }

        $rows = [];
        foreach ((array) ( $check['modules'] ?? [] ) as $item) {
            $slug = (string) ( $item['slug'] ?? '' );
            if (( $item['state'] ?? '' ) !== 'update_available' || !isset($names[$slug])) {
                continue;
            }

            $rows[] = $this->row([
                'id' => 'module:' . $slug,
                'type' => 'module',
                'targetId' => $slug,
                'name' => $names[$slug],
                'icon' => 'sl.linear.widget',
                'current' => (string) ( $item['installed_version'] ?? '' ),
                'updates_blocked' => $entitlements !== null && $entitlements->isUpdatesExpired($slug),
                'entitlement_status' => $entitlements?->statusOf($slug),
            ], ['version' => (string) ( $item['latest_version'] ?? '' )]);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $identity
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function row(array $identity, array $payload): array
    {
        $changelog = $this->safeHtml($payload['changelog_html'] ?? '');

        return $identity
        + [
            'targetType' => $identity['type'],
            'available' => (string) ( $payload['version'] ?? '' ),
            'release_date' => $this->date($payload['release_date'] ?? null),
            'size' => (int) ( $payload['size'] ?? $payload['download_size'] ?? 0 ),
            'changelog' => $changelog,
            'summary' => $this->summary($changelog),
            'tags' => $this->tags($payload['tags'] ?? []),
            'history' => $this->history($payload['previous_versions'] ?? []),
        ];
    }

    /** Release notes come from the update server and module authors; they are printed unescaped. */
    private function safeHtml(mixed $html): string
    {
        $html = is_string($html) ? trim($html) : '';

        return $html === '' ? '' : ( new HtmlSanitizer() )->sanitize($html);
    }

    private function date(mixed $value): string
    {
        $raw = trim((string) ( $value ?? '' ));
        if ($raw === '') {
            return '';
        }

        $stamp = strtotime($raw);

        return $stamp === false ? $raw : date(default_date_format(true), $stamp);
    }

    /**
     * Headings are labels, not news: only the first bullet points become the preview.
     */
    private function summary(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $body = preg_replace('#<h[1-6][^>]*>.*?</h[1-6]>#isu', '', $html) ?? $html;

        preg_match_all('#<li[^>]*>(.*?)</li>#isu', $body, $items);
        $parts = array_slice(
            array_filter(array_map(static fn(string $item): string => trim(
                preg_replace('/\s+/u', ' ', strip_tags($item)) ?? '',
            ), $items[1])),
            0,
            3,
        );

        $text = $parts !== [] ? implode(' · ', $parts) : trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? '');

        return mb_strlen($text) > 180 ? mb_substr($text, 0, 179) . '…' : $text;
    }

    /**
     * @return list<array{type: string, label: string}>
     */
    private function tags(mixed $tags): array
    {
        $out = [];

        foreach ((array) $tags as $tag) {
            if (!is_array($tag)) {
                continue;
            }

            $type = (string) ( $tag['type'] ?? '' );
            $label = (string) ( $tag['label'] ?? $type );
            if ($type === '' && $label === '') {
                continue;
            }

            $out[] = ['type' => $type, 'label' => $label];
        }

        return $out;
    }

    /**
     * @return list<array{version: string, release_date: string, changelog: string}>
     */
    private function history(mixed $versions): array
    {
        $out = [];

        foreach ((array) $versions as $version) {
            if (!is_array($version)) {
                continue;
            }

            $out[] = [
                'version' => (string) ( $version['version'] ?? '' ),
                'release_date' => $this->date($version['release_date'] ?? null),
                'changelog' => $this->safeHtml($version['changelog_html'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Engine first, then modules, then themes; alphabetical inside each.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function sortForReading(array $rows): array
    {
        usort($rows, static function (array $a, array $b): int {
            $byType = ( self::TYPE_ORDER[$a['type'] ?? ''] ?? 9 ) <=> ( self::TYPE_ORDER[$b['type'] ?? ''] ?? 9 );

            return $byType !== 0
                ? $byType
                : strnatcasecmp((string) ( $a['name'] ?? '' ), (string) ( $b['name'] ?? '' ));
        });

        return $rows;
    }
}
