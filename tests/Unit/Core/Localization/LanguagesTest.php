<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Core\Localization\Languages;
use Flute\Core\Modules\Translation\Services\LocaleResolver;
use Flute\Tests\Support\FluteTestCase;

final class LanguagesTest extends FluteTestCase
{
    public function test_every_offered_language_has_a_flag_and_a_name_in_each_locale(): void
    {
        foreach (glob(BASE_PATH . 'i18n/*/langs.php') ?: [] as $file) {
            self::assertSame([], array_diff_key(Languages::OFFERED, include $file), $file);
        }
        foreach (Languages::OFFERED as $code => $flag) {
            self::assertMatchesRegularExpression('/^[a-z]{2}$/', $code);
            self::assertFileExists(BASE_PATH . 'public/assets/img/langs/' . $flag . '.svg');
        }
    }

    public function test_an_added_language_falls_back_to_a_shipped_one_and_backs_none(): void
    {
        self::assertSame('en', LocaleResolver::primaryFallback(['kk'], 'kk'));
        self::assertSame('en', LocaleResolver::primaryFallback(['kk', 'ro'], 'kk'));
        self::assertSame('ru', LocaleResolver::primaryFallback(['kk', 'ru'], 'kk'));
        self::assertNull(LocaleResolver::primaryFallback(['ru', 'kk'], 'ru'));
    }
}
