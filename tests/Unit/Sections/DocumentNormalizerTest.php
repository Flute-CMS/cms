<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\FluteTestCase;

final class BannerV2Section extends Section
{
    public static function key(): string
    {
        return 'banner';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('sections.banner', 'sl.linear.flag', 'test', DataPolicy::none());
    }

    public static function fields(): array
    {
        return [Field::text('background')->required()->max(200)];
    }

    public static function view(): string
    {
        return 'sections::sections.banner';
    }

    public static function schemaVersion(): int
    {
        return 2;
    }

    public static function migrateSettings(array $settings, int $fromVersion): array
    {
        if ($fromVersion < 2 && isset($settings['image'])) {
            $settings['background'] = $settings['image']; // v1: image → v2: background
            unset($settings['image']);
        }

        return $settings;
    }

    public static function variants(): array
    {
        return ['default', 'wide'];
    }
}

final class DocumentNormalizerTest extends FluteTestCase
{
    private function normalizer(): DocumentNormalizer
    {
        $registry = new SectionRegistry();
        $registry->register(BannerV2Section::class);

        return new DocumentNormalizer($registry);
    }

    private function doc(array $sections, array $meta = []): array
    {
        return [
            'version' => 1,
            'meta' => $meta + ['title' => 'Т', 'slug' => 'home', 'seo' => ['description' => 'д']],
            'sections' => $sections,
        ];
    }

    public function test_known_section_is_validated_and_version_stamped(): void
    {
        $clean = $this->normalizer()->normalize($this->doc([
            [
                'id' => 's_aa11',
                'type' => 'banner',
                'schemaVersion' => 1,
                'variant' => 'wide',
                'settings' => ['image' => '/x.png', 'junk' => 'drop-me'],
                'hidden' => 1,
            ],
        ]));

        $section = $clean['sections'][0];
        self::assertSame(2, $section['schemaVersion']); // stamped with the current version
        self::assertSame('/x.png', $section['settings']['background']); // migrateSettings applied
        self::assertArrayNotHasKey('junk', $section['settings']); // unknown keys dropped
        self::assertTrue($section['hidden']); // cast to bool
    }

    public function test_an_array_where_text_belongs_is_a_field_error_not_a_warning(): void
    {
        try {
            $this->normalizer()->normalize($this->doc([['id' => ['s_aa11'], 'type' => ['banner']]], ['title' => [
                'x',
            ]]));
            self::fail('an array id was accepted');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid', $e->errors['sections.0.id']);
        }

        try {
            $this->normalizer()->normalize($this->doc([['id' => 's_aa11', 'type' => ['banner']]]));
            self::fail('an array type was kept as an unknown section');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid', $e->errors['sections.0.type']);
        }
    }

    public function test_unknown_type_is_preserved_as_opaque_structure(): void
    {
        $opaque = [
            'id' => 's_zz99',
            'type' => 'store.products',
            'schemaVersion' => 3,
            'settings' => ['weird' => ['deep' => 1]],
            'extraKey' => 'kept',
        ];
        $clean = $this->normalizer()->normalize($this->doc([$opaque]));
        self::assertSame($opaque, $clean['sections'][0]);
    }

    public function test_opaque_section_settings_pass_through_untouched(): void
    {
        $registry = new SectionRegistry();
        $registry->register(OpaqueCompatSection::class);
        $normalizer = new DocumentNormalizer($registry);

        $payload = [
            'widget' => 'UsersOnline',
            'settings' => ['nested' => ['deep' => ['x' => 1]], 'junk' => 'kept'],
            'conditions' => ['auth' => 'guest', 'device' => 'mobile'],
            'permissions' => ['some.perm'],
        ];
        $clean = $normalizer->normalize($this->doc([
            [
                'id' => 'lw_1',
                'type' => 'legacy-widget',
                'variant' => 'default',
                'settings' => $payload,
                'hidden' => 0,
            ],
        ]));

        $section = $clean['sections'][0];
        self::assertSame($payload, $section['settings'], 'opaque payload не валидируется и не режется');
        self::assertSame('legacy-widget', $section['type']);
        self::assertFalse($section['hidden']);
    }

    public function test_opaque_section_unknown_variant_falls_back_to_default(): void
    {
        $registry = new SectionRegistry();
        $registry->register(OpaqueCompatSection::class);
        $normalizer = new DocumentNormalizer($registry);

        $doc = $normalizer->normalize($this->doc([
            [
                'id' => 'lw_2',
                'type' => 'legacy-widget',
                'variant' => 'bogus',
                'settings' => ['widget' => 'X'],
            ],
        ]));

        self::assertSame('default', $doc['sections'][0]['variant']);
    }

    public function test_duplicate_ids_are_rejected_not_silently_fixed(): void
    {
        try {
            $this->normalizer()->normalize($this->doc([
                ['id' => 's_aa11', 'type' => 'banner', 'settings' => ['background' => 'x']],
                ['id' => 's_aa11', 'type' => 'unknown.type'],
            ]));
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('duplicate', $e->errors['sections.1.id']);
        }
    }

    public function test_unknown_variant_falls_back_to_default_instead_of_locking_the_document(): void
    {
        $doc = $this->normalizer()->normalize($this->doc([
            ['id' => 's_aa11', 'type' => 'banner', 'variant' => 'mega', 'settings' => ['background' => 'x']],
        ]));

        self::assertSame('default', $doc['sections'][0]['variant']);
    }

    public function test_future_schema_version_fails(): void
    {
        try {
            $this->normalizer()->normalize($this->doc([
                ['id' => 's_bb22', 'type' => 'banner', 'schemaVersion' => 9, 'settings' => ['background' => 'x']],
            ]));
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('unknown', $e->errors['sections.0.schemaVersion']);
        }
    }

    public function test_document_version_slug_and_limits(): void
    {
        $n = $this->normalizer();

        try {
            $n->normalize(['version' => 9, 'meta' => [], 'sections' => []]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('unsupported', $e->errors['version']);
        }

        foreach (DocumentNormalizer::READABLE_VERSIONS as $version) {
            self::assertSame(
                DocumentNormalizer::VERSION,
                $n->normalize(['version' => $version, 'meta' => [], 'sections' => []])['version'],
            );
        }

        // the slug is lower-cased; an invalid one is an error
        $clean = $n->normalize($this->doc([], ['slug' => 'HoMe']));
        self::assertSame('home', $clean['meta']['slug']);
        try {
            $n->normalize($this->doc([], ['slug' => 'про бел']));
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid', $e->errors['meta.slug']);
        }

        // a non-string slug (meta[slug][]=x) is invalid, not a TypeError 500
        try {
            $n->normalize($this->doc([], ['slug' => ['x']]));
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid', $e->errors['meta.slug']);
        }

        // an empty slug = null (the page is not ready to publish yet)
        $cleanDoc = $n->normalize($this->doc([], ['slug' => '']));
        self::assertNull($cleanDoc['meta']['slug']);

        // Over MAX_SECTIONS: refused.
        $many = [];
        for ($i = 0; $i <= DocumentNormalizer::MAX_SECTIONS; $i++) {
            $many[] = ['id' => 's_n' . $i, 'type' => 'banner', 'settings' => ['background' => 'x']];
        }
        try {
            $n->normalize($this->doc($many));
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['sections']);
        }
    }
}
