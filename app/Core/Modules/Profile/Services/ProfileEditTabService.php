<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Flute\Core\Support\Concerns\DefersRegistration;
use Illuminate\Support\Collection;

class ProfileEditTabService
{
    use DefersRegistration;

    /**
     * @var Collection
     */
    protected $tabs;

    public function __construct()
    {
        $this->tabs = collect();
    }

    /** @param ProfileTab|class-string<ProfileTab> $tab */
    public function register(ProfileTab|string $tab): void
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

    public function getTabs(?User $user = null): Collection
    {
        $tabs = $user !== null
            ? $this->registered()->filter(static fn(ProfileTab $tab) => $tab->canView($user))
            : $this->registered();

        return $tabs
            ->sortBy(static fn(ProfileTab $tab) => $tab->getOrder())
            ->groupBy(static fn(ProfileTab $tab) => $tab->getPath())
            ->map(static function (Collection $group) {
                $highestPriorityTab = $group->first();

                return [
                    'path' => $highestPriorityTab->getPath(),
                    'description' => $highestPriorityTab->getDescription(),
                    'title' => $highestPriorityTab->getTitle(),
                    'icon' => $highestPriorityTab->getIcon(),
                    'group' => $highestPriorityTab->getGroup(),
                    'isFullWidth' => $highestPriorityTab->isFullWidth(),
                ];
            })
            ->values();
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
}
