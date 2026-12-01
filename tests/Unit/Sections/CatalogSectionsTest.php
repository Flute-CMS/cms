<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Tests\Support\FluteTestCase;

final class CatalogSectionsTest extends FluteTestCase
{
    private const CATALOG = [
        'feature-cards' => FeatureCardsSection::class,
        'cta-banner' => CtaBannerSection::class,
        'faq' => FaqSection::class,
        'socials' => SocialsSection::class,
    ];

    public function test_every_section_honors_the_contract(): void
    {
        $validator = new SettingsValidator();

        foreach (self::CATALOG as $key => $sectionClass) {
            self::assertSame($key, $sectionClass::key());

            $meta = $sectionClass::meta();
            self::assertNotSame('', $meta->label, $key);
            self::assertNotSame('', $meta->icon, $key);
            self::assertNotSame('', $meta->category, $key);
            self::assertInstanceOf(DataPolicy::class, $meta->dataPolicy, $key);

            $variants = $sectionClass::variants();
            self::assertGreaterThanOrEqual(1, count($variants), $key);
            self::assertLessThanOrEqual(4, count($variants), $key);
            self::assertContains('default', $variants, $key);

            $defaults = $sectionClass::defaultSettings();
            $clean = $validator->validate($defaults, $sectionClass::fields());
            self::assertSame(
                $clean,
                $validator->validate($defaults + ['__junk__' => 'x'], $sectionClass::fields()),
                $key,
            );

            self::assertSame(
                $defaults,
                $sectionClass::migrateSettings($defaults, $sectionClass::schemaVersion()),
                $key,
            );

            if ($meta->dataPolicy->ttl === 0) {
                self::assertSame(
                    [],
                    ( new $sectionClass() )->data($clean, new \Flute\Core\Modules\Sections\Sections\SectionContext()),
                    $key,
                );
            }
        }
    }

    public function test_socials_projection_is_public_safe(): void
    {
        $discord = new \stdClass();
        $discord->name = 'Discord';
        $discord->url = 'https://discord.gg/example';
        $discord->icon = 'si.brands.discord';

        $evil = new \stdClass();
        $evil->name = 'Evil';
        $evil->url = 'javascript:alert(1)';
        $evil->icon = 'x';

        $projected = SocialsSection::projectSocials([$discord, $evil]);

        self::assertCount(1, $projected, 'небезопасный URL выбрасывается из проекции');
        self::assertSame(
            ['name' => 'Discord', 'url' => 'https://discord.gg/example', 'icon' => 'si.brands.discord'],
            $projected[0],
            'проекция ограничена name/url/icon',
        );
    }

    public function test_a_social_link_shows_its_address_and_its_network(): void
    {
        self::assertSame(
            ['handle' => 'discord.gg/example', 'brand' => 'is-discord'],
            SocialsSection::present('https://www.discord.gg/example/'),
        );
        self::assertSame(
            ['handle' => 'forum.example.org', 'brand' => ''],
            SocialsSection::present('https://forum.example.org'),
        );
    }

    public function test_socials_policy_is_fail_soft_and_non_empty_cached(): void
    {
        $policy = SocialsSection::meta()->dataPolicy;
        self::assertTrue($policy->failSoft);
        self::assertFalse($policy->cacheEmpty);
        self::assertGreaterThan(0, $policy->ttl);
    }
}
