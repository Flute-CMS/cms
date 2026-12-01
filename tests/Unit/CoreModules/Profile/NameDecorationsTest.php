<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\NameDecoration;
use Flute\Core\Modules\Profile\NameDecorations;
use Flute\Core\Modules\Profile\Values\Decoration;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NameDecorationsTest extends TestCase
{
    private static function user(int $id): User
    {
        $user = new User();
        $user->id = $id;

        return $user;
    }

    /** @param \ArrayObject<int, list<int>> $calls */
    private static function provider(Decoration $decoration, ?\ArrayObject $calls = null): NameDecoration
    {
        return new class($decoration, $calls ?? new \ArrayObject()) implements NameDecoration {
            /** @var array<int, true> */
            private array $known = [];

            public function __construct(
                private readonly Decoration $decoration,
                private readonly \ArrayObject $calls,
            ) {
            }

            public function preload(array $userIds): void
            {
                $this->calls[] = $userIds;
                $this->known += array_fill_keys($userIds, true);
            }

            public function provide(User $user): ?Decoration
            {
                return isset($this->known[$user->id]) ? $this->decoration : null;
            }
        };
    }

    public function test_a_list_is_preloaded_once_and_provide_answers_from_memory(): void
    {
        $calls = new \ArrayObject();
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::USER_NAME_DECORATION, self::provider(
            new Decoration(Decoration::SLOT_TAG, '[OWL]', order: 10),
            $calls,
        ));
        $names = new NameDecorations($registry, 2);

        $names->preload([1, 2, 3, 2]);
        foreach ([1, 2, 3] as $id) {
            self::assertSame('[OWL]', $names->of(self::user($id))['tag']?->label);
        }
        $names->preload([3, 1]);

        self::assertSame([[1, 2, 3]], $calls->getArrayCopy());

        $names->of(self::user(9));
        self::assertSame([[1, 2, 3], [9]], $calls->getArrayCopy(), 'a name outside any list loads itself, once');
        $names->of(self::user(9));
        self::assertCount(2, $calls);
    }

    public function test_a_badge_tint_is_a_hex_colour_or_nothing(): void
    {
        self::assertSame('#E0a100', ( new Decoration(Decoration::SLOT_BADGE, color: '#E0a100') )->color);
        self::assertNull(( new Decoration(Decoration::SLOT_BADGE, color: 'red;background:url(x)') )->color);
        self::assertNull(( new Decoration(Decoration::SLOT_BADGE) )->color);
    }

    public function test_slots_are_capped_and_the_lower_order_wins(): void
    {
        $registry = new SurfaceRegistry();
        $add = static fn(Decoration $d) => $registry->add(SurfaceKeys::USER_NAME_DECORATION, self::provider($d));
        $add(new Decoration(Decoration::SLOT_BADGE, 'Level 40', 'sl.linear.star', order: 30));
        $add(new Decoration(Decoration::SLOT_BADGE, 'Veteran', 'sl.linear.medal-ribbon', order: 10));
        $add(new Decoration(Decoration::SLOT_BADGE, 'Donor', 'sl.linear.heart', order: 20));
        $add(new Decoration(Decoration::SLOT_BADGE, 'Tester', 'sl.linear.bug', order: 20));
        $add(new Decoration(Decoration::SLOT_TAG, '[B]', order: 20));
        $add(new Decoration(Decoration::SLOT_TAG, '[A]', order: 10));
        $add(new Decoration(Decoration::SLOT_STYLE, class: 'nick-gold'));
        $add(new Decoration(Decoration::SLOT_STYLE, class: 'nick-late'));
        $add(new Decoration(Decoration::SLOT_FRAME, image: '/frames/1.png'));
        $registry->add(SurfaceKeys::USER_NAME_DECORATION, new class implements NameDecoration {
            public function preload(array $userIds): void
            {
                throw new RuntimeException('module is broken');
            }

            public function provide(User $user): ?Decoration
            {
                throw new RuntimeException('module is broken');
            }
        });
        $labels = static fn(array $badges): array => array_map(static fn(Decoration $d): string => $d->label, $badges);

        $shown = ( new NameDecorations($registry, 2) )->of(self::user(1));
        self::assertSame(['Veteran', 'Donor'], $labels($shown['badges']));
        self::assertSame('[A]', $shown['tag']?->label);
        self::assertSame('nick-gold', $shown['style']?->class);
        self::assertSame('/frames/1.png', $shown['frame']?->image);

        $names = new NameDecorations($registry, 3);
        self::assertSame(['Veteran', 'Donor', 'Tester'], $labels($names->of(self::user(1))['badges']));
        self::assertSame(['Veteran'], $labels($names->of(self::user(1), 1)['badges']));
        self::assertSame([], $names->of(self::user(1), 0)['badges']);
        self::assertSame(
            ['Veteran', 'Donor', 'Tester'],
            $labels($names->of(self::user(1), 9)['badges']),
            'a caller cannot exceed the site limit',
        );
    }
}
