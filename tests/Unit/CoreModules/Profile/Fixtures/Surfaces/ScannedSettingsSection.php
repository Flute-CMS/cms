<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserSettingsSection;
use Flute\Core\Surfaces\Attributes\UserSettingsSection as UserSettingsSectionAttribute;

#[UserSettingsSectionAttribute]
final class ScannedSettingsSection implements UserSettingsSection
{
    public function id(): string
    {
        return 'scanned.section';
    }

    public function tab(): string
    {
        return 'main';
    }

    public function title(): string
    {
        return 'Scanned';
    }

    public function fields(User $user): array
    {
        return [];
    }

    public function save(User $user, array $values): void
    {
    }
}
