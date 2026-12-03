<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * failSoft=true: a throwing section drops out and its error goes to the log; failSoft=false rethrows.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RendererFailSoftTest extends IntegrationTestCase
{
    public function test_soft_failure_keeps_the_rest_of_the_page(): void
    {
        $this->bootApp('/'); // helpers: view(), logs()

        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $registry->register(ThrowingSoftSection::class);
        $renderer = new SectionRenderer($registry);

        $html = $renderer->render($this->document('throwing-soft'), new SectionContext());

        self::assertStringContainsString('HERO-МАРКЕР-XYZ', $html); // the neighbouring section lives
        self::assertStringNotContainsString('boom', $html); // the error text goes to the log only
    }

    public function test_hard_failure_propagates(): void
    {
        $this->bootApp('/');

        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $registry->register(ThrowingHardSection::class);
        $renderer = new SectionRenderer($registry);

        $this->expectException(\RuntimeException::class);
        $renderer->render($this->document('throwing-hard'), new SectionContext());
    }

    private function document(string $throwingType): array
    {
        return [
            'sections' => [
                ['id' => 's_hero01', 'type' => 'hero', 'settings' => ['title' => 'HERO-МАРКЕР-XYZ']],
                ['id' => 's_boom01', 'type' => $throwingType, 'settings' => []],
            ],
        ];
    }
}

final class ThrowingSoftSection extends Section
{
    public static function key(): string
    {
        return 'throwing-soft';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', 'content', new DataPolicy(failSoft: true));
    }

    public static function fields(): array
    {
        return [Field::richtext('content')];
    }

    public static function view(): string
    {
        return 'sections::sections.rich-text';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        throw new \RuntimeException('boom');
    }
}

final class ThrowingHardSection extends Section
{
    public static function key(): string
    {
        return 'throwing-hard';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', 'content', new DataPolicy(failSoft: false));
    }

    public static function fields(): array
    {
        return [Field::richtext('content')];
    }

    public static function view(): string
    {
        return 'sections::sections.rich-text';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        throw new \RuntimeException('boom');
    }
}
