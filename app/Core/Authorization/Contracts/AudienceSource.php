<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization\Contracts;

use Flute\Core\Database\Entities\User;

/** Groups a module adds to {@see \Flute\Core\Authorization\Audiences} besides "everyone" and the site roles. */
interface AudienceSource
{
    /** Key prefix of this source's groups, `[a-z]+` (e.g. `priv`): a group key is `<prefix>:<id>`. */
    public function prefix(): string;

    /** What these groups are, for telling a group from a role of the same name ("privilege"). */
    public function label(): string;

    /** @return array<string, string> id => label, in the order a screen lists them */
    public function groups(): array;

    /** @return list<string> ids of the groups this account is in now */
    public function of(User $user): array;
}
