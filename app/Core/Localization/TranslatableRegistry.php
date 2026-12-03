<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Support\Concerns\DefersRegistration;
use InvalidArgumentException;

/**
 * Every source of admin-written translatable texts. Core registers its own
 * (menu, footer, pages, notifications, legal texts, settings); a module adds
 * its content from its provider's boot(): `app(TranslatableRegistry::class)->register(X::class)`.
 */
final class TranslatableRegistry
{
    use DefersRegistration;

    /** @var array<string, TranslatableSource> */
    private array $sources = [];

    /** @param TranslatableSource|class-string<TranslatableSource> $source */
    public function register(TranslatableSource|string $source): void
    {
        $this->defer($source, $this->admit(...));
    }

    private function admit(TranslatableSource $source): void
    {
        $key = $source->key();

        if (preg_match('/^[a-z0-9_-]{1,40}$/', $key) !== 1) {
            throw new InvalidArgumentException('Translatable source key must be [a-z0-9_-]: ' . $key);
        }

        $this->sources[$key] = $source;
    }

    public function has(string $key): bool
    {
        $this->settle($this->admit(...));

        return isset($this->sources[$key]);
    }

    public function get(string $key): ?TranslatableSource
    {
        $this->settle($this->admit(...));

        return $this->sources[$key] ?? null;
    }

    /** @return array<string, TranslatableSource> */
    public function all(): array
    {
        $this->settle($this->admit(...));

        return $this->sources;
    }
}
