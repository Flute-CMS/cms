<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Support\Concerns\DefersRegistration;
use Flute\Core\Support\UserData;
use Illuminate\Support\Collection;

class ProfileTabService
{
    use DefersRegistration;

    private const CACHE_KEY = 'profile_tabs_cache';

    /**
     * @var Collection
     */
    protected $tabs;

    public function __construct()
    {
        $this->tabs = collect();
    }

    /** @param ProfileTab|class-string<ProfileTab> $tab */
    public function registerTab(ProfileTab|string $tab): void
    {
        $this->defer($tab, $this->admit(...));
    }

    private function admit(ProfileTab $tab): void
    {
        ProfileTab::assertValidRegistration($tab);

        $this->tabs->push($tab);
    }

    private function registered(): Collection
    {
        $this->settle($this->admit(...));

        return $this->tabs;
    }

    /**
     * Caches current tabs for admin panel use.
     * Should be called when profile page is visited (all modules loaded).
     */
    public function cacheTabsForAdmin(): void
    {
        $tabsData = $this
            ->registered()
            ->sortBy(static fn(ProfileTab $tab) => $tab->getOrder())
            ->groupBy(static fn(ProfileTab $tab) => $tab->getPath())
            ->map(static function (Collection $group, string $path) {
                $highestPriorityTab = $group->first();

                return [
                    'id' => $path,
                    'path' => $path,
                    'title' => $highestPriorityTab->getTitle(),
                    'icon' => $highestPriorityTab->getIcon(),
                ];
            })
            ->values()
            ->toArray();

        if ($this->getCachedTabs() !== $tabsData) {
            cache()->set(self::CACHE_KEY, $tabsData, 86400 * 30);
        }
    }

    public function getCachedTabs(): array
    {
        return cache()->get(self::CACHE_KEY, []);
    }

    public function getTabs(?User $user = null): Collection
    {
        // The page and its overview both list the tabs: each tab's `canView` / `getBadge` runs once a request.
        if ($user === null) {
            return $this->listTabs(null);
        }
        $this->mark ??= new RequestMark();
        if ($this->mark->changed()) {
            $this->listed = [];
        }
        $viewer = (int) ( function_exists('user') ? user()->getCurrentUser()->id ?? 0 : 0 );

        // Which tabs this viewer gets on this profile, and their badges: kept until either account's data
        // changes ({@see UserData}) — one read instead of every module's checks.
        return $this->listed[$user->id . ':' . $viewer] ??= collect(UserData::remember(
            'profile.tabs.' . md5((string) json_encode($this->getCustomOrder())),
            [(int) $user->id, $viewer],
            fn(): array => $this->listTabs($user)->all(),
        ));
    }

    /** @var array<string, Collection> */
    private array $listed = [];

    private ?RequestMark $mark = null;

    private function listTabs(?User $user): Collection
    {
        $customOrder = $this->getCustomOrder();

        $tabs = $user !== null
            ? $this->registered()->filter(static fn(ProfileTab $tab) => $tab->canView($user))
            : $this->registered();

        $grouped = $tabs
            ->sortBy(static fn(ProfileTab $tab) => $tab->getOrder())
            ->groupBy(static fn(ProfileTab $tab) => $tab->getPath())
            ->map(static function (Collection $group) use ($user) {
                $highestPriorityTab = $group->first();

                return [
                    'path' => $highestPriorityTab->getPath(),
                    'description' => $highestPriorityTab->getDescription(),
                    'title' => $highestPriorityTab->getTitle(),
                    'icon' => $highestPriorityTab->getIcon(),
                    'isFullWidth' => $highestPriorityTab->isFullWidth(),
                    'badge' => $user !== null ? $highestPriorityTab->getBadge($user) : null,
                    'group' => $highestPriorityTab->getGroup(),
                ];
            });

        return $this->applyCustomOrder($grouped, $customOrder)->values();
    }

    /**
     * Merge the admin-defined order with the natural getOrder() sequence.
     *
     * Paths missing from the saved order keep their natural position relative to
     * the saved ones instead of being dumped at the end — a core tab like
     * `overview` (order 0) must stay first even though the stored order predates it.
     *
     * @param array<int,string> $customOrder
     */
    private function applyCustomOrder(Collection $grouped, array $customOrder): Collection
    {
        if (empty($customOrder)) {
            return $grouped;
        }

        $natural = $grouped->keys()->all();
        $naturalIndex = array_flip($natural);

        $paths = [];
        foreach ($customOrder as $path) {
            if ($grouped->has($path) && !in_array($path, $paths, true)) {
                $paths[] = $path;
            }
        }

        foreach ($natural as $path) {
            if (in_array($path, $paths, true)) {
                continue;
            }

            $position = 0;
            foreach ($paths as $index => $placed) {
                if (( $naturalIndex[$placed] ?? PHP_INT_MAX ) < $naturalIndex[$path]) {
                    $position = $index + 1;
                }
            }

            array_splice($paths, $position, 0, [$path]);
        }

        $ordered = collect();
        foreach ($paths as $path) {
            $ordered->put($path, $grouped->get($path));
        }

        return $ordered;
    }

    public function getAllRegisteredTabs(): Collection
    {
        return $this->registered();
    }

    /**
     * Unique tab paths for admin sorting.
     * Prefers cache; falls back to currently registered tabs.
     */
    public function getUniqueTabPaths(): Collection
    {
        $customOrder = $this->getCustomOrder();
        $cachedTabs = $this->getCachedTabs();

        if (!empty($cachedTabs)) {
            $grouped = collect($cachedTabs)
                ->filter(
                    static fn($tab) => (
                        is_array($tab)
                        && isset($tab['path'])
                        && ProfileTab::isValidSlug((string) $tab['path'])
                    ),
                )
                ->keyBy('path');
        } else {
            $grouped = $this
                ->registered()
                ->sortBy(static fn(ProfileTab $tab) => $tab->getOrder())
                ->groupBy(static fn(ProfileTab $tab) => $tab->getPath())
                ->map(static function (Collection $group, string $path) {
                    $highestPriorityTab = $group->first();

                    return [
                        'id' => $path,
                        'path' => $path,
                        'title' => $highestPriorityTab->getTitle(),
                        'icon' => $highestPriorityTab->getIcon(),
                    ];
                });
        }

        return $this->applyCustomOrder($grouped, $customOrder)->values();
    }

    public function renderTabsByPath(string $path, User $user): string
    {
        $tabs = $this->getTabsByPath($path)->filter(static fn(ProfileTab $tab) => $tab->canView($user));

        $content = '';

        foreach ($tabs as $tab) {
            if ($styles = $tab->getStyles()) {
                template()->addStyle($styles);
            }

            if ($scripts = $tab->getScripts()) {
                template()->addScript($scripts);
            }

            $tabContent = $tab->getContent($user);

            if ($layout = $tab->getLayout()) {
                $tabContent = view($layout, ['content' => $tabContent])->render();
            }

            $content .= $tabContent;
        }

        return $content;
    }

    public function getTabsByPath(string $path): Collection
    {
        if (!ProfileTab::isValidSlug($path)) {
            return collect();
        }

        return $this
            ->registered()
            ->filter(static fn(ProfileTab $tab) => $tab->getPath() === $path)
            ->sortBy(static fn(ProfileTab $tab) => $tab->getOrder());
    }

    private function getCustomOrder(): array
    {
        $customOrder = config('profile.tabs_order', []);

        if (!is_array($customOrder)) {
            return [];
        }

        return array_values(array_filter(
            $customOrder,
            static fn($path) => is_string($path) && ProfileTab::isValidSlug($path),
        ));
    }
}
