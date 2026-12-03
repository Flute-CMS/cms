<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A key a language lacks is shown in English, never as the key itself. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LocaleFallbackTest extends IntegrationTestCase
{
    public function test_a_key_missing_in_a_language_is_shown_in_english(): void
    {
        $app = $this->bootApp();
        $english = (array) require BASE_PATH . 'i18n/en/validator.php';
        $locales = array_diff(
            array_map(
                static fn(string $file): string => basename(dirname($file)),
                glob(BASE_PATH . 'i18n/*/validator.php') ?: [],
            ),
            ['en'],
        );
        self::assertNotEmpty($locales);

        foreach ($locales as $locale) {
            $app->get(ConfigurationService::class)->set('lang.available', ['en', $locale]);
            $app->setLang($locale);
            self::assertSame($locale, translation()->getTranslator()->getLocale());

            // Every locale is translated today: drop the key from this one so the fallback path runs.
            translation()->trans('validator.address.label');
            $catalogue = translation()->getTranslator()->getCatalogue($locale);
            $kept = array_filter(
                $catalogue->all('validator'),
                static fn(string $id): bool => !str_starts_with($id, 'address.'),
                ARRAY_FILTER_USE_KEY,
            );
            $catalogue->replace($kept, 'validator');

            foreach ($english['address'] as $key => $text) {
                self::assertSame(
                    str_replace(':address', 'shop', $text),
                    translation()->trans('validator.address.' . $key, [':address' => 'shop']),
                    $locale,
                );
            }
        }
    }
}
