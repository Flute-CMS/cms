<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

trait KnowsSpokenLocale
{
    /**
     * The language the visitor signed up in, when it is not the site's own: their notifications and e-mails
     * come in what they were reading. null = the site default.
     */
    private function spokenLocale(): ?string
    {
        $lang = app()->getLang();

        return is_string($lang)
        && $lang !== config('lang.locale')
        && in_array($lang, (array) config('lang.available'), true)
            ? $lang
            : null;
    }
}
