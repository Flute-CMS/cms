<?php

declare(strict_types = 1);

namespace Flute\Core\Localization {
    require_once dirname(__DIR__, 2) . '/Support/localization_config_stub.php';
}

namespace Flute\Tests\Unit\Sections {
    use DateTimeImmutable;
    use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
    use Flute\Core\Modules\Sections\Document\SectionDocumentException;
    use Flute\Core\Modules\Sections\Sections\Catalog;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Tests\Support\FluteTestCase;

    final class ShowcaseSectionsTest extends FluteTestCase
    {
        private DocumentNormalizer $normalizer;

        protected function setUp(): void
        {
            parent::setUp();
            $GLOBALS['__lt_config'] = ['lang.locale' => 'en', 'lang.available' => ['en']];
            $registry = new SectionRegistry();
            foreach ([
                Catalog\SliderSection::class,
                Catalog\GallerySection::class,
                Catalog\CountdownSection::class,
                Catalog\PricingSection::class,
                Catalog\TestimonialsSection::class,
                Catalog\LogosSection::class,
            ] as $class) {
                $registry->register($class);
            }
            $this->normalizer = new DocumentNormalizer($registry);
        }

        private function normalize(string $type, array $settings): array
        {
            return $this->normalizer->normalize([
                'version' => DocumentNormalizer::VERSION,
                'meta' => ['title' => 't', 'slug' => 'x'],
                'sections' => [['id' => 'a', 'type' => $type, 'settings' => $settings]],
            ])['sections'][0];
        }

        public function test_every_new_block_normalizes_with_its_defaults(): void
        {
            foreach (['slider', 'gallery', 'countdown', 'pricing', 'testimonials', 'logos'] as $type) {
                self::assertSame($type, $this->normalize($type, [])['type']);
            }
            self::assertSame('6', $this->normalize('slider', [])['settings']['autoplay']);
        }

        public function test_repeaters_are_capped(): void
        {
            $plan = ['name' => 'VIP', 'price' => '99 ₽'];

            $this->expectException(SectionDocumentException::class);
            $this->normalize('pricing', ['plans' => array_fill(0, 7, $plan)]);
        }

        public function test_a_script_link_is_refused(): void
        {
            $this->expectException(SectionDocumentException::class);
            $this->normalize('logos', [
                'items' => [['image' => 'assets/img/x.png', 'name' => 'A', 'link' => 'javascript:alert(1)']],
            ]);
        }

        public function test_countdown_reads_a_date_and_counts_down_to_zero(): void
        {
            $GLOBALS['__lt_config']['app.timezone'] = 'UTC';
            $until = Catalog\CountdownSection::until('2026-12-31 18:00');

            self::assertNotNull($until);
            self::assertNull(Catalog\CountdownSection::until('31.12.2026'));
            self::assertNull(Catalog\CountdownSection::until(''));
            self::assertSame(
                ['d' => 1, 'h' => 2, 'm' => 3, 's' => 4],
                Catalog\CountdownSection::left($until, $until->modify('-1 day -2 hours -3 minutes -4 seconds')),
            );
            self::assertSame(
                ['d' => 0, 'h' => 0, 'm' => 0, 's' => 0],
                Catalog\CountdownSection::left($until, new DateTimeImmutable('2027-01-01')),
            );
        }

        public function test_pricing_points_are_the_non_empty_lines(): void
        {
            self::assertSame(['A', 'B c'], Catalog\PricingSection::points("A\n\n  B c \r\n"));
            self::assertSame([], Catalog\PricingSection::points(null));
        }
    }
}
