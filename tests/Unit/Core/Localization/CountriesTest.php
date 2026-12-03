<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Core\Localization\Countries;
use Flute\Tests\Support\FluteTestCase;

final class CountriesTest extends FluteTestCase
{
    public function test_every_country_with_a_flag_is_offered_by_its_code(): void
    {
        $names = Countries::names('en');

        self::assertArrayHasKey('DE', $names);
        self::assertArrayNotHasKey('GB-ENG', $names, 'only ISO alpha-2 countries');
        if (class_exists(\Locale::class)) {
            self::assertArrayNotHasKey('EN', $names, 'a language flag is not a country');
        }
        self::assertSame(
            array_keys(Countries::flags()),
            array_values(array_intersect(array_keys(Countries::flags()), array_keys($names))),
        );
        self::assertSame(class_exists(\Locale::class) ? 'Germany' : 'DE', $names['DE']);
    }

    public function test_a_flag_is_found_by_any_case_and_nothing_else_is(): void
    {
        self::assertNotNull(Countries::flag('de'));
        self::assertNotNull(Countries::flag('DE'));
        self::assertNull(Countries::flag('xx'));
        self::assertNull(Countries::flag('../langs/de'));
    }
}
