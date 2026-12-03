<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Modules\Sections\Providers\SectionsServiceProvider;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterFollowUp;
use Throwable;

/**
 * The «what does your community play» choice: a starter with its game cover.
 */
final class GameStarters
{
    private const MENU_ICONS = [
        'home' => 'sl.linear.home-2',
        'rules' => 'sl.linear.shield-check',
        'servers' => 'sl.linear.server',
        'contacts' => 'sl.linear.chat-round-line',
        'donate' => 'sl.linear.cart-large-2',
    ];

    /** Starter key → cover file stem under `public/assets/img/games/covers`. */
    private const COVERS = [
        'cs2' => '730',
        'cs16' => '10',
        'minecraft' => 'minecraft',
        'rust' => '252490',
        'gmod' => '4000',
        'scpsl' => 'scpsl',
    ];

    /**
     * @return list<array{key: string, label: string, hint: string, cover: ?string, pages: list<string>}>
     */
    public function all(string $lang): array
    {
        try {
            $starters = app(StarterCatalog::class)->all();
        } catch (Throwable $e) {
            logs('installer')->warning('Site starters are not available: ' . $e->getMessage());

            return [];
        }

        $out = [];

        foreach ($starters as $key => $starter) {
            $cover = self::COVERS[$key] ?? null;
            $pages = [];

            foreach ((array) ( $starter['pages'] ?? [] ) as $page) {
                $title = is_array($page) ? StarterCatalog::pick($page['title'] ?? '', $lang) : '';

                if ($title !== '') {
                    $pages[] = $title;
                }
            }

            $out[] = [
                'key' => (string) $key,
                'label' => StarterCatalog::pick($starter['label'] ?? $key, $lang),
                'hint' => StarterCatalog::pick($starter['hint'] ?? '', $lang),
                'cover' => $cover !== null ? "assets/img/games/covers/{$cover}-300.webp" : null,
                'pages' => $pages,
            ];
        }

        return $out;
    }

    /** Lays the starter over the site's draft. */
    public function apply(string $key): bool
    {
        try {
            // Section types register when an installed site boots; this one is not installed yet.
            $registry = app(SectionRegistry::class);

            if ($registry->all() === []) {
                SectionsServiceProvider::sections($registry);
            }

            $applier = app(StarterApplier::class);
            $roles = array_column($applier->plan($key) ?? [], 'role');

            return $roles !== [] && $applier->apply($key, $roles, true) !== null;
        } catch (Throwable $e) {
            logs('installer')->warning("Site starter «{$key}» was not applied: " . $e->getMessage());

            return false;
        }
    }

    /**
     * Publishes the starter: a site that opens on an empty page reads as a broken install.
     */
    public function publish(string $key): bool
    {
        try {
            if (app(SitePublisher::class)->publish(null, null, 'install') === 0) {
                return false;
            }
        } catch (Throwable $e) {
            logs('installer')->warning('Site starter was not published: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        }

        try {
            $this->menu($key);
        } catch (Throwable $e) {
            logs('installer')->warning('Site menu was not filled: ' . $e->getMessage(), ['exception' => $e]);
        }

        try {
            app(StarterFollowUp::class)->remember($key);
        } catch (Throwable $e) {
            logs('installer')->warning('Site starter follow-up was not recorded: ' . $e->getMessage());
        }

        return true;
    }

    private function menu(string $key): void
    {
        if (NavbarItem::query()->count() > 0) {
            return;
        }

        $position = 0;

        foreach (app(StarterApplier::class)->plan($key) ?? [] as $row) {
            $item = new NavbarItem();
            $item->title = $row['title'];
            $item->url = $row['role'] === 'home' ? '/' : '/' . $row['slug'];
            $item->icon = self::MENU_ICONS[$row['role']] ?? 'sl.linear.document-text';
            $item->position = $position++;
            $item->save();
        }
    }
}
