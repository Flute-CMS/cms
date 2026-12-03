<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ProfileStatusBadgesTest extends TestCase
{
    private PlayerTimeline $timeline;

    protected function setUp(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $add = static function (?Badge $badge) use ($registry): void {
            $registry->add(SurfaceKeys::PLAYER_BADGE, new class($badge) implements PlayerHeaderBadge {
                public function __construct(
                    private readonly ?Badge $badge,
                ) {
                }

                public function provide(Player $player): ?Badge
                {
                    return $this->badge;
                }
            });
        };

        $add(new Badge('vip', 'VIP', severity: 20));
        $add(new Badge('ban', 'Banned', Badge::TONE_DANGER, severity: 90));
        $add(new Badge('mute', 'Muted', Badge::TONE_WARNING, severity: 60, visibility: Badge::VISIBILITY_OWNER));
        $add(new Badge('note', 'Staff note', severity: 10, visibility: Badge::VISIBILITY_STAFF));
        $add(null);
        $registry->add(SurfaceKeys::PLAYER_BADGE, new class implements PlayerHeaderBadge {
            public function provide(Player $player): ?Badge
            {
                throw new RuntimeException('broken module');
            }
        });

        $this->timeline = new PlayerTimeline($registry);
    }

    /** @param list<Badge> $badges */
    private static function ids(array $badges): array
    {
        return array_map(static fn(Badge $b): string => $b->id, $badges);
    }

    public function test_guest_sees_public_only_sorted_by_severity_and_faulty_provider_skipped(): void
    {
        $badges = $this->timeline->visibleBadges([new Player()], owner: false, staff: false);

        $this->assertSame(['ban', 'vip'], self::ids($badges));
    }

    public function test_owner_sees_owner_badges_but_not_staff_ones(): void
    {
        $badges = $this->timeline->visibleBadges([new Player()], owner: true, staff: false);

        $this->assertSame(['ban', 'mute', 'vip'], self::ids($badges));
    }

    public function test_staff_sees_everything(): void
    {
        $badges = $this->timeline->visibleBadges([new Player()], owner: false, staff: true);

        $this->assertSame(['ban', 'mute', 'vip', 'note'], self::ids($badges));
    }

    public function test_badges_of_several_players_are_deduplicated_by_id(): void
    {
        $badges = $this->timeline->visibleBadges([new Player(), new Player()], owner: false, staff: false);

        $this->assertSame(['ban', 'vip'], self::ids($badges));
    }

    public function test_badge_defaults_stay_backward_compatible(): void
    {
        $badge = new Badge('x', 'X');

        $this->assertSame(Badge::VISIBILITY_PUBLIC, $badge->visibility);
        $this->assertSame([], $badge->details);
        $this->assertFalse($badge->isAlert());
        $this->assertTrue(( new Badge('y', 'Y', Badge::TONE_WARNING) )->isAlert());
    }
}
