<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Concerns\TemplateCore\HandlesSections;
use PHPUnit\Framework\TestCase;

final class SectionMarkupTest extends TestCase
{
    public function test_nested_views_see_resolved_pushes_and_later_views_see_new_pushes(): void
    {
        $template = new class {
            use HandlesSections;

            private array $sectionPushes = [];

            private bool $resolvingSections = false;

            private ?bool $partialAnswer = null;

            private array $assetUrls = [];

            private array $loadedStyles = [];

            private array $loadedScripts = [];

            public function markup(): array
            {
                return $this->sectionMarkup();
            }
        };

        self::assertSame([], $template->markup());
        $template->prependToSection('head', 'first');
        $template->prependToSectionDeferred('head', static function () use ($template): string {
            self::assertSame(['head' => 'first'], $template->markup());
            $template->prependToSection('other', 'nested');

            return ' second';
        });

        $resolved = ['head' => 'first second', 'other' => 'nested'];
        self::assertSame($resolved, $template->markup());
        self::assertSame($resolved, $template->markup());

        $template->prependToSection('head', ' third');
        self::assertSame(['head' => 'first second third', 'other' => 'nested'], $template->markup());

        $template->clearSectionPushes();
        self::assertSame([], $template->markup());
    }
}
