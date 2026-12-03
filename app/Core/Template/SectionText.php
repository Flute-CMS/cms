<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Illuminate\Support\Facades\View;

/**
 * A Blade section read as text for a layout to print escaped once: stored sections are already escaped, so they are decoded first.
 */
final class SectionText
{
    public static function of(string $section): string
    {
        return self::plain((string) View::yieldContent($section));
    }

    public static function plain(string $escaped): string
    {
        return trim(htmlspecialchars_decode($escaped, ENT_QUOTES));
    }
}
