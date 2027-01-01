<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Seo;

use Flute\Core\Database\Entities\User;
use Flute\Core\Seo\JsonLd;
use PHPUnit\Framework\TestCase;

final class JsonLdTest extends TestCase
{
    private const BASE = 'https://example.test';

    public function test_script_is_valid_json_that_cannot_close_the_tag(): void
    {
        $html = JsonLd::script([
            '@type' => 'Thing',
            'name' => 'Rock & "Roll" </script><b>',
            'none' => null,
            'empty' => '',
            'list' => [null, 'a'],
        ]);

        self::assertStringStartsWith('<script type="application/ld+json">', $html);
        self::assertSame(1, substr_count($html, '</script>'));
        self::assertStringNotContainsString('<b>', $html);

        $data = json_decode(substr($html, 35, -9), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(
            [
                '@context' => 'https://schema.org',
                '@type' => 'Thing',
                'name' => 'Rock & "Roll" </script><b>',
                'list' => ['a'],
            ],
            $data,
        );
    }

    public function test_person_without_a_public_profile_has_no_address(): void
    {
        self::assertSame(['@type' => 'Person', 'name' => 'Deleted', 'url' => null], JsonLd::person(null, 'Deleted'));

        $user = new User();
        $user->name = 'Shy';
        $user->hidden = true;
        self::assertSame(['@type' => 'Person', 'name' => 'Shy', 'url' => null], JsonLd::person($user, 'Deleted'));
    }

    public function test_home_page_publishes_site_and_organization(): void
    {
        $graph = JsonLd::page(
            self::BASE,
            self::BASE . '/',
            'Home',
            'About us',
            'ru',
            'Arena',
            self::BASE . '/logo.svg',
            true,
        );

        self::assertSame(['WebSite', 'Organization', 'WebPage'], array_column($graph['@graph'], '@type'));
        self::assertSame(self::BASE . '/#organization', $graph['@graph'][0]['publisher']['@id']);
        self::assertSame(self::BASE . '/#website', $graph['@graph'][2]['isPartOf']['@id']);
    }

    public function test_a_page_identifies_its_main_entity_by_the_canonical_address(): void
    {
        $url = self::BASE . '/guide?lang=en';
        $page = JsonLd::page(self::BASE, $url, 'Guide', 'Read this', 'en', 'Arena', '', false, false, [
            '@type' => 'TechArticle',
            'headline' => 'Guide',
        ]);
        self::assertSame($url . '#webpage', $page['mainEntity']['mainEntityOfPage']['@id']);
        self::assertSame($url, $page['mainEntity']['url']);
        self::assertSame('Read this', $page['mainEntity']['description']);
        self::assertSame(
            'CollectionPage',
            JsonLd::page(self::BASE, $url, 'Guides', '', 'en', 'Arena', '', false, true)['@type'],
        );
    }

    public function test_other_page_points_at_the_site(): void
    {
        $page = JsonLd::page(self::BASE, self::BASE . '/news', 'News', '', 'en', 'Arena', '', false);

        self::assertSame('WebPage', $page['@type']);
        self::assertSame(['@id' => self::BASE . '/#website'], $page['isPartOf']);
        self::assertArrayNotHasKey('@graph', $page);
    }
}
