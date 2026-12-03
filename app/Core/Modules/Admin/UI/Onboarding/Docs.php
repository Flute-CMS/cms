<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

use Flute\Core\App;

/** Links into the Flute documentation in the admin's language (ru or en). */
final class Docs
{
    public const BASE = 'https://docs.flute-cms.com';

    public static function url(string $path = 'start/first-steps', ?string $lang = null): string
    {
        if ($lang === null) {
            try {
                $app = app(); // @mago-expect analysis:mixed-assignment — the container helper is untyped
                $lang = $app instanceof App ? $app->getLang() : 'en';
            } catch (\Throwable) {
                $lang = 'en';
            }
        }
        $lang = $lang === 'ru' ? 'ru' : 'en';

        return self::BASE . '/' . $lang . ( $path !== '' ? '/' . ltrim($path, '/') : '' );
    }
}
