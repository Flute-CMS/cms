<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\ModuleBlocks;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

/**
 * What a starter needs to know about this site at apply time: languages, payments, server blocks, block looks, role addresses.
 * Server blocks come from modules only: without one, a starter has no server block.
 */
final class StarterSite
{
    private const EXTRA_MAX = 2;

    private const LANGUAGES = ['ru', 'en'];

    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly ReservedSlugRegistry $reserved,
        private readonly SectionRegistry $registry,
        private readonly ComponentSources $sources,
    ) {
    }

    /**
     * @return array<string, mixed> StarterBuilder's `$env` without `slugs`
     *
     * @mago-ignore analysis:mixed-array-index,mixed-assignment,mixed-property-access — untyped JSON / container data, narrowed where read
     */
    public function environment(): array
    {
        [$servers, $extra] = self::serverBlocks();
        $presets = [];

        foreach ($this->presets->blocks() as $preset) {
            $presets[$preset->key] = ['key' => $preset->key, 'version' => $preset->version, 'type' => $preset->type];
        }

        return [
            'base' => self::baseLocale(),
            'locales' => LocaleText::locales(),
            'store' => self::storeOpen(),
            'servers' => $servers,
            'extra' => $extra,
            'presets' => $presets,
            'blocks' => array_keys($this->registry->all()),
            'sources' => array_keys($this->sources->all()),
            'gameServers' => self::gameServers(),
        ];
    }

    /**
     * Where each page of the starter goes: role => {slug, page id or null}.
     *
     * @param list<array<string, mixed>> $pages
     * @return array<string, array{slug: string, page: ?int, name: string}>
     *
     * @mago-ignore analysis:invalid-type-cast,less-specific-nested-return-statement,mixed-argument,mixed-array-index,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public function targets(array $pages): array
    {
        $existing = self::existing();
        $taken = array_fill_keys(array_keys($existing), true);
        $out = [];

        foreach ($pages as $page) {
            $role = (string) $page['role'];
            $slugs = array_values(array_filter((array) ( $page['slugs'] ?? [$role] ), 'is_string'));
            $hit = null;

            foreach ($slugs as $slug) {
                if (isset($existing[$slug]) && $this->free($slug)) {
                    $hit = ['slug' => $slug, 'page' => $existing[$slug]['id'], 'name' => $existing[$slug]['name']];
                    break;
                }
            }

            if ($hit === null) {
                foreach ($slugs as $slug) {
                    if (!isset($taken[$slug]) && $this->free($slug)) {
                        $hit = ['slug' => $slug, 'page' => null, 'name' => ''];
                        break;
                    }
                }
            }

            if ($hit !== null) {
                $taken[$hit['slug']] = true;
                $out[$role] = $hit;
            }
        }

        return $out;
    }

    /** No system or module route answers at this address (a page left there from before the module is unreachable). */
    private function free(string $slug): bool
    {
        return !$this->reserved->isListed($slug) && !$this->reserved->isReserved($slug);
    }

    /**
     * Roles whose address already answers as a route of the site (a module's own section):
     * the starter makes no page there, and a link to the role goes to that route.
     *
     * @param array<mixed> $pages
     * @return array<string, string> role => slug
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public function routed(array $pages): array
    {
        $out = [];

        foreach ($pages as $page) {
            $role = is_array($page) && is_string($page['role'] ?? null) ? $page['role'] : '';

            foreach (array_filter((array) ( $page['slugs'] ?? [$role] ), 'is_string') as $slug) {
                if ($role !== '' && !$this->reserved->isListed($slug) && $this->reserved->isReserved($slug)) {
                    $out[$role] = $slug;
                    break;
                }
            }
        }

        return $out;
    }

    /** The editor's own language when a starter speaks it, else the site default, else English. */
    public static function baseLocale(): string
    {
        foreach ([LocaleText::currentLocale(), LocaleText::defaultLocale()] as $locale) {
            if (in_array($locale, self::LANGUAGES, true)) {
                return $locale;
            }
        }

        return 'en';
    }

    /**
     * Pages by address, the published one and the one typed into the draft; a live page keeps its address over another's draft.
     *
     * @return array<string, array{id: int, name: string}>
     *
     * @mago-ignore analysis:missing-magic-method,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private static function existing(): array
    {
        $live = [];
        $drafts = [];

        foreach (SectionPage::query()->fetchAll() as $page) {
            if (!$page instanceof SectionPage) {
                continue;
            }

            $row = ['id' => $page->id, 'name' => $page->name];
            $draft = is_array($page->draft['meta'] ?? null) ? $page->draft['meta']['slug'] ?? null : null;

            if (is_string($page->slug) && $page->slug !== '') {
                $live[$page->slug] = $row;
            }
            if (is_string($draft) && $draft !== '') {
                $drafts[$draft] ??= $row;
            }
        }

        return $live + $drafts;
    }

    /**
     * The first enabled server of each game.
     *
     * @return array<string, int> game key => server id
     */
    private static function gameServers(): array
    {
        $out = [];

        try {
            foreach (Server::query()->where('enabled', true)->orderBy('id')->fetchAll() as $server) {
                if ($server instanceof Server) {
                    $out[$server->mod] ??= $server->id;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    private static function storeOpen(): bool
    {
        try {
            return PaymentGateway::query()->where('enabled', true)->count() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The block for "our servers" ('' when no module offers one) and up to two more server blocks
     * for the servers page: blocks a module added to the catalog that pick servers; the first
     * `<owner>.servers` is the main one.
     *
     * @return array{0: string, 1: list<array{type: string, title: array<string, string>}>}
     *
     * @mago-ignore analysis:impossible-assignment,mixed-argument,mixed-assignment,no-value — untyped JSON / container data, narrowed where read
     */
    public static function serverBlocks(): array
    {
        $primary = '';
        $extra = [];

        foreach (ModuleBlocks::all() as $key => $class) {
            $key = (string) $key;

            if (!BlockCatalog::offered($class) || !self::picksServers($class::fields())) {
                continue;
            }

            if ($primary === '' && str_ends_with($key, '.servers')) {
                $primary = $key;

                continue;
            }

            $label = $class::meta()->label;
            $extra[] = ['type' => $key, 'title' => ['ru' => __($label, [], 'ru'), 'en' => __($label, [], 'en')]];
        }

        return [$primary, array_slice($extra, 0, self::EXTRA_MAX)];
    }

    /** @param array<Field> $fields */
    private static function picksServers(array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field->type() === Field::SERVER || self::picksServers($field->subFields())) {
                return true;
            }
        }

        return false;
    }
}
