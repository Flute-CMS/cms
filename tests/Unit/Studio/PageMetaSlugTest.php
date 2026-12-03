<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Content\PageMeta;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageMetaSlugTest extends TestCase
{
    public static function typed(): array
    {
        return [
            'slashes and spaces' => ['/About Us/', 'about-us'],
            'inner slash' => ['blog/news', 'blog-news'],
            'underscores' => ['new_page', 'new-page'],
            'already clean' => ['faq', 'faq'],
            'only slashes' => ['//', ''],
            'bad characters stay for the check' => ['ab#c', 'ab#c'],
        ];
    }

    #[DataProvider('typed')]
    public function testSlugIsNormalizedAsTyped(string $raw, string $slug): void
    {
        self::assertSame($slug, PageMeta::slug($raw));
    }

    public function testPatternAcceptsOnlyCleanAddresses(): void
    {
        self::assertMatchesRegularExpression(PageMeta::SLUG, 'about-us');
        self::assertDoesNotMatchRegularExpression(PageMeta::SLUG, 'ab#c');
        self::assertDoesNotMatchRegularExpression(PageMeta::SLUG, '-about');
    }
}
