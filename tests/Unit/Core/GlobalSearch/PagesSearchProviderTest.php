<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 3) . '/Support/localization_config_stub.php';

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(): object
        {
            return new class {
                public function getLang(): string
                {
                    return $GLOBALS['__lt_lang'];
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = [], ?string $locale = null): string
        {
            return ['def.home' => ['en' => 'Home', 'ru' => 'Главная']][$key][$locale] ?? $key;
        }
    }
}

namespace Flute\Core\Modules\GlobalSearch\SearchProviders {
    use Flute\Core\Localization\LocaleText;

    function __(string $key): string
    {
        return $key;
    }

    function url(string $path): string
    {
        return 'https://cms.test' . $path;
    }

    // @mago-expect lint:function-name — stands in for the global helper of the same name.
    function transValue(mixed $value): string
    {
        return LocaleText::pick(LocaleText::toMap($value));
    }
}

namespace Flute\Tests\Unit\Core\GlobalSearch {
    use Flute\Core\Database\Entities\Page;
    use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;
    use Flute\Core\Modules\GlobalSearch\SearchProviders\PagesSearchProvider;
    use PHPUnit\Framework\TestCase;
    use ReflectionMethod;

    /** Site search shows a translated page in the visitor's language, never its stored JSON map. */
    final class PagesSearchProviderTest extends TestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['__lt_config'] = ['lang.locale' => 'en', 'lang.available' => ['en', 'ru', 'de']];
            $GLOBALS['__lt_lang'] = 'ru';
        }

        public function test_result_title_and_preview_are_picked_text_not_json(): void
        {
            $page = new Page();
            $page->id = 7;
            $page->route = '/rules';
            $page->title = '{"en":"Rules","ru":"Правила","de":"Regeln"}';
            $page->description = '{"en":"Read first","ru":"Прочтите"}';

            $result = $this->searchResult($page);

            self::assertSame('Правила', $result->title);
            self::assertSame('Прочтите', $result->meta['description']);
        }

        public function test_missing_language_falls_back_to_the_default(): void
        {
            $GLOBALS['__lt_lang'] = 'pl';
            $page = new Page();
            $page->id = 8;
            $page->route = '/prl';
            $page->title = '{"en":"PRL Fixture","uk":"PRL Fixture UA"}';
            $page->description = null;

            $result = $this->searchResult($page);

            self::assertSame('PRL Fixture', $result->title);
            self::assertSame('', $result->meta['description']);
        }

        private function searchResult(Page $page): SearchResult
        {
            $method = new ReflectionMethod(PagesSearchProvider::class, 'createResult');

            return $method->invoke(new PagesSearchProvider(), $page, 1);
        }
    }
}
