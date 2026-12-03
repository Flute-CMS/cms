<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Contracts;

/**
 * A channel that joins some templates by default ("push for the personal ones"); the admin's edit of a template overrides it.
 */
interface JoinsTemplatesByDefault
{
    public function joinsByDefault(string $templateKey): bool;
}
