<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Menu;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Players\Values\IdentityRef;
use Throwable;

/** Who is looking at the menu, where, and what their renderer can draw. */
final class MenuContext
{
    /**
     * @param string $game platform game reported by the plugin (`minecraft`, `cs2`, …)
     * @param array<string, mixed> $renderer menu capabilities: images, descriptions, html, qr, …
     */
    public function __construct(
        public readonly Server $server,
        public readonly IdentityRef $identity,
        public readonly ?User $user,
        public readonly string $name,
        public readonly string $locale,
        public readonly string $game = '',
        public readonly array $renderer = [],
    ) {
    }

    public function can(string $capability): bool
    {
        return !empty($this->renderer[$capability]);
    }

    public function titleLimit(): int
    {
        $max = (int) ( $this->renderer['max_title_len'] ?? 0 );

        return $max > 0 ? min(32, $max) : 32;
    }

    /** @param array<string, mixed> $replace */
    public function t(string $key, array $replace = []): string
    {
        return __($key, $replace, $this->locale);
    }

    /**
     * Runs a contributor in the player's language, so text it builds with __() or dates it formats follow the
     * menu locale rather than the site's.
     *
     * @template T
     * @param callable(): T $run
     * @return T
     */
    public function inLocale(callable $run): mixed
    {
        try {
            $translator = app(TranslationService::class)->getTranslator();
        } catch (Throwable) {
            return $run();
        }

        $previous = $translator->getLocale();
        if ($this->locale === '' || $this->locale === $previous) {
            return $run();
        }

        $translator->setLocale($this->locale);
        try {
            return $run();
        } finally {
            $translator->setLocale($previous);
        }
    }
}
