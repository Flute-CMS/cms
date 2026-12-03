<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Exceptions;

use Flute\Admin\UI\Onboarding\Docs;
use RuntimeException;

/**
 * The module was written for Flute 1.x: it is never installed, turned on or updated until its author adapts it.
 */
final class ModuleNeedsAdaptationException extends RuntimeException
{
    public static function of(string $moduleKey): self
    {
        return new self(sprintf(
            'Module %s was written for Flute 1.x and needs adaptation for Flute 2.0: %s',
            $moduleKey,
            self::docsUrl(),
        ));
    }

    public static function docsUrl(): string
    {
        return Docs::url('modules/adapting-to-2-0');
    }
}
