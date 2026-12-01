<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\MotionSpec;
use Flute\Tests\Support\FluteTestCase;

/** Block animation presets: only named values survive, defaults are not stored, markup is attribute-safe. */
final class MotionSpecTest extends FluteTestCase
{
    public function test_only_presets_survive(): void
    {
        self::assertSame(
            ['enter' => 'fade-up', 'duration' => 'slow', 'delay' => 'long', 'hover' => 'lift', 'parallax' => true],
            MotionSpec::normalize([
                'enter' => 'fade-up',
                'duration' => 'slow',
                'delay' => 'long',
                'hover' => 'lift',
                'parallax' => true,
                'x' => 1,
            ]),
        );
        self::assertSame([], MotionSpec::normalize(['enter' => 'spin', 'hover' => '"><b>', 'parallax' => 'yes']));
        self::assertSame([], MotionSpec::normalize('fade'));
    }

    public function test_defaults_and_timing_without_an_entrance_are_not_stored(): void
    {
        self::assertSame(
            ['enter' => 'fade'],
            MotionSpec::normalize(['enter' => 'fade', 'duration' => 'normal', 'delay' => 'none']),
        );
        self::assertSame(['hover' => 'zoom'], MotionSpec::normalize(['hover' => 'zoom', 'duration' => 'slow']));
    }

    public function test_attributes(): void
    {
        self::assertSame(' data-fs-enter="stagger" data-fs-duration="fast" data-fs-parallax', MotionSpec::attributes([
            'enter' => 'stagger',
            'duration' => 'fast',
            'parallax' => true,
        ]));
        self::assertSame('', MotionSpec::attributes(['enter' => '" onload="x']));
    }

    public function test_draft_op_and_normalizer_keep_the_presets(): void
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $doc = [
            'version' => 3,
            'meta' => ['title' => 'T'],
            'sections' => [['id' => 's_a', 'type' => 'hero', 'settings' => ['title' => 'Hi']]],
        ];

        $doc = DraftOps::setMotion($doc, 's_a', ['enter' => 'scale-in', 'hover' => 'bogus']);
        self::assertSame(['enter' => 'scale-in'], $doc['sections'][0]['motion']);

        $clean = ( new DocumentNormalizer($registry) )->normalize($doc);
        self::assertSame(['enter' => 'scale-in'], $clean['sections'][0]['motion']);

        $cleared = DraftOps::setMotion($doc, 's_a', []);
        self::assertArrayNotHasKey('motion', $cleared['sections'][0]);
    }
}
