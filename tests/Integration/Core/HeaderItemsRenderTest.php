<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\User;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Template\Contracts\HeaderItem;
use Flute\Core\Template\HeaderItems;
use Flute\Core\Template\Values\HeaderElement;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/** The header seam end to end: providers of SurfaceKeys::HEADER_ITEM, HeaderItems, the theme's header list. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HeaderItemsRenderTest extends IntegrationTestCase
{
    private string $views;

    public function test_the_theme_draws_registered_items_in_order_for_those_they_are_for(): void
    {
        $this->bootApp();
        $this->views = sys_get_temp_dir() . '/flute-header-' . bin2hex(random_bytes(4));
        mkdir($this->views);
        file_put_contents($this->views . '/chip.blade.php', '<span class="chip">{{ $label }}</span>');
        template()->addNamespace('phpunitheader', $this->views);

        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::HEADER_ITEM, self::item('cart <3', 20, guests: false));
        $registry->add(SurfaceKeys::HEADER_ITEM, self::item('online', 10));
        $registry->add(SurfaceKeys::HEADER_ITEM, self::item('staff', 5), permission: 'admin.phpunit');
        $registry->add(SurfaceKeys::HEADER_ITEM, new class implements HeaderItem {
            public function provide(?User $viewer): ?HeaderElement
            {
                throw new RuntimeException('a broken module');
            }
        });
        $items = new HeaderItems($registry);

        $guest = $this->drawn($items->for(null, static fn(): bool => false));
        self::assertSame(1, substr_count($guest, '<li'));
        self::assertStringContainsString('<span class="chip">online</span>', $guest);

        $member = new User();
        $member->id = 7;
        $html = $this->drawn($items->for($member, static fn(): bool => false));
        self::assertSame(2, substr_count($html, 'data-header-item'));
        self::assertLessThan(strpos($html, 'cart'), strpos($html, 'online'), 'lower order first');
        self::assertStringContainsString('cart &lt;3', $html);
        self::assertStringNotContainsString('staff', $html, 'an item behind a permission is not drawn without it');

        self::assertSame(3, substr_count($this->drawn($items->for($member, static fn(): bool => true)), '<li'));
    }

    protected function tearDown(): void
    {
        if (isset($this->views)) {
            array_map(unlink(...), glob($this->views . '/*') ?: []);
            rmdir($this->views);
        }

        parent::tearDown();
    }

    /** @param list<HeaderElement> $items */
    private function drawn(array $items): string
    {
        return view('flute::components.header.items', ['items' => $items])->render();
    }

    private static function item(string $label, int $order, bool $guests = true): HeaderItem
    {
        return new class($label, $order, $guests) implements HeaderItem {
            public function __construct(
                private readonly string $label,
                private readonly int $order,
                private readonly bool $guests,
            ) {
            }

            public function provide(?User $viewer): ?HeaderElement
            {
                return (
                    $viewer === null && !$this->guests
                        ? null
                        : new HeaderElement('phpunitheader::chip', ['label' => $this->label], $this->order)
                );
            }
        };
    }
}
