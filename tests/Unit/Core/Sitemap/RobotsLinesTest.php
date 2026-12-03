<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Sitemap;

use Flute\Core\Sitemap\RobotsLines;
use PHPUnit\Framework\TestCase;

final class RobotsLinesTest extends TestCase
{
    public function test_the_five_directives_pass_and_blank_lines_drop(): void
    {
        $text =
            "User-agent: Googlebot\r\n\n  Disallow: /private  \nAllow: /*.css\nDisallow:\n"
            . "Crawl-delay: 2.5\nSitemap: https://site.test/news.xml";

        self::assertNull(RobotsLines::refusedLine($text));
        self::assertSame(
            [
                'User-agent: Googlebot',
                'Disallow: /private',
                'Allow: /*.css',
                'Disallow:',
                'Crawl-delay: 2.5',
                'Sitemap: https://site.test/news.xml',
            ],
            RobotsLines::lines($text),
        );
    }

    public function test_anything_else_is_refused_by_its_line(): void
    {
        foreach ([
            'Host: mirror.test',
            '# a comment',
            'Disallow: private',
            'Crawl-delay: soon',
            'Sitemap: /sitemap.xml',
            'User-agent: two words',
            '<script>alert(1)</script>',
        ] as $line) {
            self::assertSame($line, RobotsLines::refusedLine("Allow: /\n" . $line), $line);
            self::assertSame(['Allow: /'], RobotsLines::lines("Allow: /\n" . $line), $line);
        }
    }

    public function test_lines_past_the_length_cap_are_not_served(): void
    {
        $text = str_repeat("Disallow: /a\n", 200);

        self::assertLessThanOrEqual(RobotsLines::MAX_LENGTH, strlen(implode("\n", RobotsLines::lines($text))));
    }
}
