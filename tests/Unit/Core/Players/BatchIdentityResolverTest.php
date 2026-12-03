<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Players\Contracts\PlayerIdentityResolver;
use Flute\Core\Players\Contracts\ResolvesInBatch;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;

final class BatchIdentityResolverTest extends TestCase
{
    /** @var list<array{0: string, 1: list<array-key>}> who was asked, with which keys */
    public static array $calls = [];

    protected function setUp(): void
    {
        self::$calls = [];
    }

    public function test_a_batch_resolver_is_asked_once_for_the_whole_list(): void
    {
        $refs = ['a' => new IdentityRef('bedrock', '1'), 'b' => new IdentityRef('bedrock', '2')];

        $players = self::service(self::batch('bedrock'))->resolveMany($refs);

        self::assertSame([['bedrock:many', ['a', 'b']]], self::$calls);
        self::assertSame(['a', 'b'], array_keys($players));
        self::assertSame('bedrock-1', $players['a']?->name);
        self::assertSame('bedrock-2', $players['b']?->name);
    }

    public function test_a_plain_resolver_still_answers_one_by_one_and_the_first_resolver_wins(): void
    {
        $players = self::service(self::plain('xbox'), self::batch('xbox'))
            ->resolveMany([
                new IdentityRef('xbox', '1'),
                new IdentityRef('xbox', '2'),
            ]);

        self::assertSame(
            [['xbox:one', []], ['xbox:one', []]],
            self::$calls,
            'Nothing is left for the second resolver.',
        );
        self::assertSame('xbox-plain-1', $players[0]?->name);
    }

    public function test_refs_a_resolver_does_not_support_never_reach_it(): void
    {
        $players = self::service(self::batch('bedrock'), self::plain('xbox'))
            ->resolveMany([
                'x' => new IdentityRef('xbox', '7'),
                'b' => new IdentityRef('bedrock', '1'),
            ]);

        self::assertSame([['bedrock:many', ['b']], ['xbox:one', []]], self::$calls);
        self::assertSame('xbox-plain-7', $players['x']?->name);
        self::assertSame('bedrock-1', $players['b']?->name);
    }

    private static function service(PlayerIdentityResolver ...$resolvers): PlayerService
    {
        $registry = new SurfaceRegistry();
        foreach ($resolvers as $resolver) {
            $registry->add(SurfaceKeys::PLAYER_IDENTITY_RESOLVER, $resolver);
        }

        return new PlayerService($registry);
    }

    private static function plain(string $type): PlayerIdentityResolver
    {
        return new class($type) implements PlayerIdentityResolver {
            public function __construct(
                private readonly string $type,
            ) {
            }

            public function supports(IdentityRef $ref): bool
            {
                return $ref->type === $this->type;
            }

            public function resolve(IdentityRef $ref): ?PlayerIdentity
            {
                BatchIdentityResolverTest::$calls[] = [$this->type . ':one', []];

                return BatchIdentityResolverTest::identity($this->type . '-plain-' . $ref->value);
            }
        };
    }

    private static function batch(string $type): PlayerIdentityResolver
    {
        return new class($type) implements PlayerIdentityResolver, ResolvesInBatch {
            public function __construct(
                private readonly string $type,
            ) {
            }

            public function supports(IdentityRef $ref): bool
            {
                return $ref->type === $this->type;
            }

            public function resolve(IdentityRef $ref): ?PlayerIdentity
            {
                BatchIdentityResolverTest::$calls[] = [$this->type . ':one', []];

                return null;
            }

            public function resolveMany(array $refs): array
            {
                BatchIdentityResolverTest::$calls[] = [$this->type . ':many', array_keys($refs)];

                return array_map(fn(IdentityRef $ref): PlayerIdentity => BatchIdentityResolverTest::identity(
                    $this->type . '-' . $ref->value,
                ), $refs);
            }
        };
    }

    public static function identity(string $name): PlayerIdentity
    {
        $player = new Player();
        $player->name = $name;
        $identity = new PlayerIdentity();
        $identity->player = $player;

        return $identity;
    }
}
