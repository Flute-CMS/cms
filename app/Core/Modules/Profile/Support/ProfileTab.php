<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Support;

use Flute\Core\Database\Entities\User;

abstract class ProfileTab
{
    private const SLUG_PATTERN = '/\A[a-z0-9](?:[a-z0-9_-]{0,62}[a-z0-9])?\z/i';

    abstract public function getId(): string;

    abstract public function getPath(): string;

    abstract public function getTitle(): string;

    /**
     * @return \Illuminate\View\View|string
     */
    abstract public function getContent(User $user);

    /** Lower numbers sort first. */
    public function getOrder(): int
    {
        return 100;
    }

    public function getIcon(): ?string
    {
        return null;
    }

    /**
     * Group key the tab is listed under. Settings tabs: `account`, `personal`, `billing`; null lands in the trailing
     * "other" group. Profile page tabs: `game`, `progress`, `community`, `account`, labelled `profile.tab_groups.<key>`;
     * null stays on top, unlabelled.
     */
    public function getGroup(): ?string
    {
        return null;
    }

    public function canView(User $user): bool
    {
        return true;
    }

    public function getDescription(): ?string
    {
        return null;
    }

    /** Short count shown next to the tab title (e.g. "12"); null hides it. Keep it cheap. */
    public function getBadge(User $user): ?string
    {
        return null;
    }

    public function getLayout(): ?string
    {
        return null;
    }

    public function isFullWidth(): bool
    {
        return false;
    }

    public function getStyles(): ?string
    {
        return null;
    }

    public function getScripts(): ?string
    {
        return null;
    }

    public static function assertValidRegistration(self $tab): void
    {
        $id = $tab->getId();
        if (!self::isValidSlug($id)) {
            throw new \InvalidArgumentException('Profile tab id must be a non-empty route-safe slug.');
        }

        $path = $tab->getPath();
        if (!self::isValidSlug($path)) {
            throw new \InvalidArgumentException('Profile tab path must be a non-empty route-safe slug.');
        }

        if ($tab->getOrder() < 0) {
            throw new \InvalidArgumentException('Profile tab order must be greater than or equal to zero.');
        }
    }

    public static function isValidSlug(string $slug): bool
    {
        return preg_match(self::SLUG_PATTERN, $slug) === 1;
    }
}
