<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\MessageCatalogue;

/** A lang file deleted while the sources manifest is still trusted is an empty domain, not a failed page. */
final class LangFileLoader extends PhpFileLoader
{
    public function load(mixed $resource, string $locale, string $domain = 'messages'): MessageCatalogue
    {
        return is_string($resource) && !is_file($resource)
            ? new MessageCatalogue($locale)
            : parent::load($resource, $locale, $domain);
    }
}
