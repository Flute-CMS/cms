<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Support;

use Closure;
use Flute\Core\Database\Entities\User;

/**
 * A sub-tab of the profile «Overview» tab. Cards declare the section they live in
 * via ProfileOverviewCard::getSection().
 */
class ProfileOverviewSection
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly ?string $icon = null,
        public readonly int $order = 100,
        private readonly ?Closure $visibility = null,
    ) {
    }

    public function canView(User $user): bool
    {
        return $this->visibility === null || ( $this->visibility )($user) === true;
    }
}
