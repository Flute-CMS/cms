<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * Optional on a {@see UserSettingsSection}: markup under its title — text, state rows, action links.
 * A section with this and no fields is informational: drawn without a form and a «Save», never saved.
 */
interface UserSettingsBody
{
    /** Rendered HTML, escaped by the section itself. */
    public function body(User $user): string;
}
