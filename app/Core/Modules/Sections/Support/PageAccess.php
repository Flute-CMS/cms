<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Services\UserService;

/** Who may read a page: its permissions first, then its visibility — the one rule for the page and its fragments. */
final class PageAccess
{
    public const OK = 'ok';
    public const FORBIDDEN = 'forbidden';
    public const LOGIN = 'login';

    public static function of(SectionPage $page, UserService $users): string
    {
        // admin.boss passes permissions but not visibility.
        $permissions = array_filter($page->permissions ?? []);

        if ($permissions !== [] && !$users->can('admin.boss')) {
            $allowed = false;

            foreach ($permissions as $permission) { // @mago-expect analysis:mixed-assignment — json permissions column has no generic
                if ($users->can((string) $permission)) {
                    $allowed = true;

                    break;
                }
            }

            if (!$allowed) {
                return self::FORBIDDEN;
            }
        }

        $isLoggedIn = $users->isLoggedIn();

        if ($page->isAccessibleBy($isLoggedIn)) {
            return self::OK;
        }

        return !$isLoggedIn && $page->visibleOnlyForLoggedIn ? self::LOGIN : self::FORBIDDEN;
    }
}
