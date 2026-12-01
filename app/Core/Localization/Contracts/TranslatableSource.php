<?php

declare(strict_types = 1);

namespace Flute\Core\Localization\Contracts;

use Flute\Core\Localization\TranslatableText;

/**
 * A group of admin-written texts that can be translated into every site
 * language (menu items, pages, a module's own content). Listed on the admin
 * Translations screen; register with `app(TranslatableRegistry::class)->register()`.
 */
interface TranslatableSource
{
    /** Stable id: lowercase letters, digits, `-`, `_`. */
    public function key(): string;

    /** Group name shown to the admin, already translated. */
    public function label(): string;

    /** Permission needed to see and change these texts. */
    public function permission(): string;

    /** @return iterable<TranslatableText> */
    public function texts(): iterable;

    /**
     * Store every language of one text; languages missing from $map are removed.
     *
     * @param array<string, string> $map locale => text
     */
    public function write(string $id, array $map): void;
}
