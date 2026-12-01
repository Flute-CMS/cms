<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;
use Flute\Core\Modules\Profile\Support\ProfileOverviewLayout;
use Flute\Core\Modules\Profile\Support\ProfileOverviewSection;
use PHPUnit\Framework\TestCase;

final class ProfileOverviewLayoutTest extends TestCase
{
    public function test_cards_follow_section_then_card_order_and_load_lazily_from_the_first_wide_block(): void
    {
        $service = new ProfileOverviewService([]);
        $service->registerSection(new ProfileOverviewSection('later', 'Later', order: 20));
        $service->registerSection(new ProfileOverviewSection('first', 'First', order: 0));
        $service->registerCard(self::card('b', 'first', 30));
        $service->registerCard(self::card('a', 'first', 10));
        $service->registerCard(self::card('list', 'first', 5, wide: true));
        $service->registerCard(self::card('c', 'later', 1));
        $service->registerCard(self::card('hidden', 'first', 0, visible: false));

        $layout = $service->layout(new User());

        self::assertSame(['a', 'b', 'c'], self::ids($layout['cards']));
        self::assertSame(['list'], $layout['lazy'], 'a wide block nobody placed stands after the tiles');
        self::assertSame(['a', 'b', 'c', 'list'], self::ids($service->only(new User(), [
            'c',
            'list',
            'b',
            'a',
            'hidden',
        ])));
    }

    public function test_cards_without_registered_sections_still_lay_out(): void
    {
        $service = new ProfileOverviewService([]);
        $service->registerCard(self::card('x', 'general', 2));
        $service->registerCard(self::card('y', 'general', 1));

        self::assertSame(['y', 'x'], self::ids($service->layout(new User())['cards']));
    }

    public function test_only_the_first_tiles_are_asked_now_the_rest_load_when_near(): void
    {
        $service = new ProfileOverviewService([]);
        foreach (['a', 'b', 'c', 'd'] as $i => $id) {
            $service->registerCard(self::card($id, 'general', $i));
        }
        $service->registerCard(self::card('gone', 'general', 9, visible: false));

        $layout = $service->layout(new User());

        self::assertSame(['a', 'b', 'c'], self::ids($layout['cards']));
        self::assertSame(['d', 'gone'], $layout['lazy'], 'past the first three, nothing is asked yet');
        self::assertSame(['d'], self::ids($service->only(new User(), ['d', 'gone'])));
    }

    public function test_the_owners_arrangement_orders_sizes_and_hides_cards(): void
    {
        $service = new ProfileOverviewService([
            'columns' => 4,
            'cards' => [
                ['id' => 'c', 'span' => 8],
                ['id' => 'a', 'hidden' => true],
                ['id' => 'module-off', 'span' => 6],
                ['id' => 'bad id', 'span' => 6],
                ['id' => 'b', 'span' => 5],
            ],
        ]);
        foreach (['a', 'b', 'c', 'new'] as $i => $id) {
            $service->registerCard(self::card($id, 'general', $i));
        }
        $service->registerCard(self::card('list', 'general', 9, wide: true));

        $service->registerCard(self::card('late', 'general', 10));

        $layout = $service->layout(new User());
        $settings = $layout['settings'];

        self::assertSame(
            ['c', 'b', 'new'],
            self::ids($layout['cards']),
            'named cards first, an unnamed one after them',
        );
        self::assertSame(
            ['c', 'a', 'b', 'new', 'late', 'list'],
            self::ids($service->arrangeable()),
            'the editor lists hidden cards too',
        );
        self::assertSame(['late', 'list'], $layout['lazy']);
        self::assertSame([3], $layout['skeletons']);

        $placedWide = new ProfileOverviewService(['cards' => [['id' => 'list'], ['id' => 'a']]]);
        $placedWide->registerCard(self::card('a', 'general', 0));
        $placedWide->registerCard(self::card('list', 'general', 9, wide: true));
        self::assertSame(
            ['list', 'a'],
            $placedWide->layout(new User())['lazy'],
            'a card after a lazy one is lazy too, so the order holds',
        );
        self::assertSame(
            [8, 3, 3, 12],
            [
                $settings->span('c', false),
                $settings->span('b', false),
                $settings->span('new', false),
                $settings->span('list', true),
            ],
            'an unknown width falls back to the grid: a quarter of four columns, the whole row for a wide block',
        );
        self::assertSame([], $service->only(new User(), ['a']), 'a hidden card cannot be asked for by id');
        self::assertSame(
            ['c', 'a', 'module-off', 'b'],
            array_column($settings->toArray()['cards'], 'id'),
            'an entry of a card not registered now is kept',
        );
    }

    public function test_a_saved_arrangement_keeps_entries_it_was_not_shown(): void
    {
        $stored = ProfileOverviewLayout::parse(['cards' => [['id' => 'off', 'span' => 6], ['id' => 'a', 'span' => 4]]]);
        $posted = ProfileOverviewLayout::parse(['columns' => 2, 'cards' => [['id' => 'a', 'span' => 12]]]);

        self::assertSame(
            [
                'columns' => 2,
                'cards' => [
                    ['id' => 'a', 'span' => 12, 'hidden' => false],
                    ['id' => 'off', 'span' => 6, 'hidden' => false],
                ],
            ],
            $posted->keeping($stored)->toArray(),
        );
    }

    public function test_a_card_links_nowhere_unless_it_says_so(): void
    {
        self::assertNull(self::card('x', 'general', 0)->getUrl(new User()));
    }

    /**
     * @param iterable<ProfileOverviewCard> $cards
     * @return list<string>
     */
    private static function ids(iterable $cards): array
    {
        $ids = [];
        foreach ($cards as $card) {
            $ids[] = $card->getId();
        }

        return $ids;
    }

    private static function card(
        string $id,
        string $section,
        int $order,
        bool $wide = false,
        bool $visible = true,
    ): ProfileOverviewCard {
        return new class($id, $section, $order, $wide, $visible) extends ProfileOverviewCard {
            public function __construct(
                private readonly string $id,
                private readonly string $section,
                private readonly int $order,
                private readonly bool $wide,
                private readonly bool $visible,
            ) {
            }

            public function getId(): string
            {
                return $this->id;
            }

            public function getTitle(): string
            {
                return $this->id;
            }

            public function getContent(User $user): string
            {
                return '';
            }

            public function getSection(): string
            {
                return $this->section;
            }

            public function getOrder(): int
            {
                return $this->order;
            }

            public function isWide(): bool
            {
                return $this->wide;
            }

            public function canView(User $user): bool
            {
                return $this->visible;
            }
        };
    }
}
