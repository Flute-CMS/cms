<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Modules\Translation\Services\LocaleResolver;
use Flute\Tests\Support\FluteTestCase;

final class LocaleResolverTest extends FluteTestCase
{
    public function test_resolve_picks_first_available_candidate(): void
    {
        $locale = LocaleResolver::resolve(['en', 'ru'], ['de', 'ru', 'en'], 'en');

        self::assertSame('ru', $locale);
    }

    public function test_resolve_skips_non_string_and_empty_candidates(): void
    {
        $locale = LocaleResolver::resolve(['en', 'ru'], [null, '', 42, ['ru'], 'en'], 'ru');

        self::assertSame('en', $locale);
    }

    public function test_resolve_falls_back_to_default_when_nothing_matches(): void
    {
        $locale = LocaleResolver::resolve(['en', 'ru'], ['de', 'fr'], 'en');

        self::assertSame('en', $locale);
    }

    public function test_primary_fallback_prefers_english(): void
    {
        self::assertSame('en', LocaleResolver::primaryFallback(['ru', 'en', 'de'], 'ru'));
    }

    public function test_primary_fallback_picks_first_other_locale_when_english_unavailable(): void
    {
        self::assertSame('de', LocaleResolver::primaryFallback(['de', 'ru'], 'ru'));
    }

    public function test_primary_fallback_returns_null_when_no_alternative(): void
    {
        self::assertNull(LocaleResolver::primaryFallback(['en'], 'en'));
    }

    public function test_is_valid_switch_rejects_unknown_or_non_string_values(): void
    {
        self::assertTrue(LocaleResolver::isValidSwitch('ru', ['en', 'ru']));
        self::assertFalse(LocaleResolver::isValidSwitch('de', ['en', 'ru']));
        self::assertFalse(LocaleResolver::isValidSwitch(['ru'], ['en', 'ru']));
        self::assertFalse(LocaleResolver::isValidSwitch('', ['en', 'ru']));
        self::assertFalse(LocaleResolver::isValidSwitch(null, ['en', 'ru']));
    }
}
