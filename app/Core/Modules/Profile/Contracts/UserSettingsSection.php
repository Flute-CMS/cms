<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Surfaces\Values\Field;

/**
 * A group of the user's own settings shown inside an existing settings tab.
 */
interface UserSettingsSection
{
    /** Route-safe and unique, prefixed by the module: `mymodule.privacy`. */
    public function id(): string;

    /** Path of the settings tab the section belongs to (`main`, `account`, `notifications`, …). */
    public function tab(): string;

    public function title(): string;

    /** @return list<Field> */
    public function fields(User $user): array;

    /** @param array<string, mixed> $values validated by the core against fields(), declared names only */
    public function save(User $user, array $values): void;
}
