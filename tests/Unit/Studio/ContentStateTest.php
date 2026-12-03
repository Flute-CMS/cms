<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\ContentState;
use Flute\Core\Modules\Studio\Content\EditSurface;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Tests\Support\FluteTestCase;

final class ContentStateTest extends FluteTestCase
{
    private SectionRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new SectionRegistry();
        $this->registry->register(HeroSection::class);
    }

    public function test_a_live_document_older_than_a_field_default_is_not_a_change(): void
    {
        $live = ['version' => 3, 'sections' => [['id' => 'h1', 'type' => 'hero', 'settings' => []]]];
        $draft = ( new DocumentNormalizer($this->registry) )->normalizeZone($live);

        self::assertNotSame($live, $draft);

        $state = $this->state()->of(self::zone($draft, $live));

        self::assertFalse($state['dirty']);
        self::assertSame(['added' => 0, 'removed' => 0, 'changed' => 0], $state['changes']);
    }

    public function test_a_real_edit_still_is_one(): void
    {
        $live = ['version' => 3, 'sections' => [['id' => 'h1', 'type' => 'hero', 'settings' => []]]];
        $draft = [
            'version' => 3,
            'sections' => [...$live['sections'], ['id' => 'h2', 'type' => 'hero', 'settings' => []]],
        ];

        $state = $this->state()->of(self::zone($draft, $live));

        self::assertTrue($state['dirty']);
        self::assertSame(1, $state['changes']['added']);
    }

    private function state(): ContentState
    {
        return new ContentState(
            $this->registry,
            self::bare(SectionRenderer::class),
            self::bare(PresetRegistry::class),
            self::bare(BlockCatalog::class),
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function bare(string $class): object
    {
        return ( new \ReflectionClass($class) )->newInstanceWithoutConstructor();
    }

    private static function zone(array $draft, array $live): EditSurface
    {
        return new class($draft, $live) implements EditSurface {
            public function __construct(
                private readonly array $draft,
                private readonly array $live,
            ) {
            }

            public function id(): int
            {
                return 0;
            }

            public function zone(): string
            {
                return 'test.zone';
            }

            public function name(): string
            {
                return 'Test';
            }

            public function revision(): int
            {
                return 2;
            }

            public function draft(): array
            {
                return $this->draft;
            }

            public function published(): array
            {
                return $this->live;
            }

            public function isPublished(): bool
            {
                return true;
            }

            public function saveDraft(array $doc, int $revision): int
            {
                return $revision;
            }

            public function publishDraft(int $revision): int
            {
                return $revision;
            }

            public function discardDraft(int $revision): int
            {
                return $revision;
            }

            public function reload(): ?EditSurface
            {
                return $this;
            }
        };
    }
}
