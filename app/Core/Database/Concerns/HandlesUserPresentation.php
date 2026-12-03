<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Flute\Core\Database\Entities\User;

/**
 * How a user is shown: display name, profile address and visibility, presence.
 *
 * Composed into {@see User}; kept outside `Entities/`, where every file is read as an entity.
 */
trait HandlesUserPresentation
{
    public function getDisplayName(string $class = '', bool $withColor = true, bool $link = false): string
    {
        try {
            $renderer = app(\Flute\Core\Services\UserNameRenderer::class);
            if ($renderer instanceof \Flute\Core\Services\UserNameRenderer) {
                return $renderer->render($this, $class, $withColor, $link);
            }
        } catch (\Throwable $e) {
            unset($e);
        }

        return e($this->name);
    }

    public function getUrl(): string
    {
        return !empty($this->uri) ? $this->uri : (string) $this->id;
    }

    /** A hidden profile opens only for its owner and for those who manage users. */
    public function profileOpensForViewer(): bool
    {
        if (!$this->hidden) {
            return true;
        }

        $viewer = user();

        return (
            $viewer->isLoggedIn()
            && ( $viewer->id === $this->id || $viewer->can('admin.users') || $viewer->can('admin.users.view') )
        );
    }

    /** The profile address for the current visitor, null where the profile would not open for them. */
    public function profileUrlForViewer(): ?string
    {
        return $this->profileOpensForViewer() ? (string) url(route('profile.show', ['id' => $this->getUrl()])) : null;
    }

    public function isOnline(): bool
    {
        $now = new \DateTimeImmutable();
        $lastLogged = $this->last_logged;
        if ($lastLogged === null) {
            return false;
        }
        $interval = $now->getTimestamp() - $lastLogged->getTimestamp();

        return $interval <= self::IS_ONLINE_TIME;
    }

    public function getLastLoggedPhrase(): string
    {
        if (!$this->last_logged) {
            return __('def.not_online');
        }

        $lastLogged = carbon($this->last_logged);

        if ((int) $lastLogged->diffInMonths() > 3) {
            return __('def.not_online');
        }

        return $lastLogged->diffForHumans();
    }
}
