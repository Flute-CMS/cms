<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api\GameLink;

use Flute\Core\Api\GameLink\EventNormalizer;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

/** Every plugin dialect ends in one payload; nothing a plugin sends breaks the intake. */
final class EventNormalizerTest extends FluteTestCase
{
    private const VICTIM = '76561198000000001';
    private const ATTACKER = '76561198000000002';

    public function test_death_dialects_end_in_one_shape(): void
    {
        $victim = new IdentityRef('steam', self::VICTIM);
        $canonical = [
            'attacker' => ['type' => 'steam', 'value' => self::ATTACKER],
            'attacker_name' => 'Killer',
            'weapon' => 'ak47',
            'headshot' => true,
        ];

        // CS2: a bare SteamID64; CS 1.6: killer / killer_name and STEAM_0 notation; canonical: an object.
        foreach ([
            ['attacker' => self::ATTACKER, 'attacker_name' => 'Killer', 'weapon' => 'ak47', 'headshot' => true],
            ['killer' => 'steam:STEAM_0:0:19867137', 'killer_name' => 'Killer', 'weapon' => 'ak47', 'headshot' => 1],
            [
                'attacker' => ['type' => 'steam', 'value' => self::ATTACKER],
                'attacker_name' => 'Killer',
                'weapon' => 'ak47',
                'headshot' => 'true',
            ],
        ] as $dialect) {
            self::assertEquals($canonical, $this->normalize(EventNormalizer::DEATH, $dialect, $victim));
        }

        $bare = $this->normalize(EventNormalizer::DEATH, [], $victim);
        self::assertSame(['weapon' => '', 'headshot' => false], $bare, 'a death by the world has no attacker');

        $junk = $this->normalize(
            EventNormalizer::DEATH,
            [
                'attacker' => ['type' => 'steam', 'value' => ['nested']],
                'assister' => 'minecraft:069a79f4-44e9-4726-a5be-fca90e38aaf5',
                'weapon' => str_repeat('w', 500),
                'headshot' => ['yes'],
                'match_id' => str_repeat('m', 500),
                'round' => -3,
                'flutecs2' => ['distance' => 12.5],
            ],
            $victim,
        );
        self::assertArrayNotHasKey('attacker', $junk);
        self::assertArrayNotHasKey('round', $junk);
        self::assertSame(64, strlen($junk['weapon']));
        self::assertSame(64, strlen($junk['match_id']));
        self::assertFalse($junk['headshot']);
        self::assertSame(['distance' => 12.5], $junk['flutecs2'], 'a plugin key passes through');
        self::assertSame('minecraft', $junk['assister']['type']);

        $hit = static fn(mixed $zone): array => ['hitgroup' => $zone];
        self::assertSame('chest', $this->normalize(EventNormalizer::DEATH, $hit('chest'), $victim)['hitgroup']);
        self::assertArrayNotHasKey('hitgroup', $this->normalize(EventNormalizer::DEATH, $hit('tail'), $victim));
        self::assertArrayNotHasKey('hitgroup', $this->normalize(EventNormalizer::DEATH, $hit(['head']), $victim));

        self::assertArrayNotHasKey(
            'attacker',
            $this->normalize(EventNormalizer::DEATH, ['attacker' => self::ATTACKER], null),
            'a bare id has no type without the victim',
        );
    }

    public function test_tags_of_a_kill_and_counters_keep_only_words_and_positive_numbers(): void
    {
        $victim = new IdentityRef('steam', self::VICTIM);
        $death = $this->normalize(
            EventNormalizer::DEATH,
            ['tags' => ['no_scope', 'no_scope', 'Bad Word', 7, 'thru_smoke', ...array_fill(0, 20, 'x')]],
            $victim,
        );
        self::assertSame(['no_scope', 'thru_smoke', 'x'], $death['tags']);
        self::assertArrayNotHasKey('tags', $this->normalize(EventNormalizer::DEATH, ['tags' => 'no_scope'], $victim));

        self::assertSame(
            ['counters' => ['shots' => 41, 'mvp' => 1], 'round' => 14],
            $this->normalize(EventNormalizer::STATS, [
                'counters' => [
                    'shots' => 41,
                    'mvp' => '1',
                    'hits' => 0,
                    'damage' => -5,
                    'Bad Word' => 3,
                    4 => 9,
                    'npcs' => PHP_INT_MAX,
                ],
                'round' => 14,
            ]),
        );
        self::assertSame(['counters' => []], $this->normalize(EventNormalizer::STATS, ['counters' => 'x']));
        $many = array_combine(array_map(static fn(int $i): string => 'c' . $i, range(1, 60)), range(1, 60));
        self::assertCount(32, $this->normalize(EventNormalizer::STATS, ['counters' => $many])['counters']);
    }

    public function test_quit_round_and_match_payloads(): void
    {
        self::assertSame(['seconds' => 90], $this->normalize(EventNormalizer::QUIT, ['duration' => 90]));
        self::assertSame(['seconds' => 7], $this->normalize(EventNormalizer::QUIT, ['session_seconds' => '7']));
        self::assertEquals(
            ['seconds' => 5, 'reason' => 'kicked'],
            $this->normalize(EventNormalizer::QUIT, ['seconds' => 5, 'duration' => 900, 'reason' => 'kicked']),
        );
        self::assertSame([], $this->normalize(EventNormalizer::QUIT, ['seconds' => -1]));

        self::assertEquals(
            ['winner' => 'ct', 'scores' => ['ct' => 8, 't' => 5], 'round' => 13, 'map' => 'de_mirage'],
            $this->normalize(EventNormalizer::ROUND_END, [
                'winner' => 'ct',
                'scores' => ['ct' => 8, 't' => 5, 'bad' => 'x'],
                'round' => 13,
                'map' => 'de_mirage',
                'reason' => ['array'],
            ]),
        );
        self::assertEquals(
            ['winner' => '', 'scores' => []],
            $this->normalize(EventNormalizer::ROUND_END, ['scores' => 'x']),
        );

        $start = $this->normalize(EventNormalizer::MATCH_START, [
            'match_id' => 'm1',
            'map' => 'de_dust2',
            'teams' => array_fill(0, 20, ['key' => 'ct', 'name' => 'CT', 'score' => 1]) + [99 => 'junk'],
        ]);
        self::assertCount(8, $start['teams']);
        self::assertSame(['key' => 'ct', 'name' => 'CT', 'score' => 1], $start['teams'][0]);

        self::assertEquals(
            ['match_id' => 'm1', 'scores' => ['ct' => 16]],
            $this->normalize(EventNormalizer::MATCH_END, [
                'match_id' => 'm1',
                'scores' => ['ct' => 16],
                'winner' => '',
            ]),
        );

        $own = ['anything' => ['goes' => true]];
        self::assertSame($own, $this->normalize('myplugin.event', $own), 'an unknown type is left alone');
    }

    public function test_sanction_dialects_end_in_one_shape(): void
    {
        $player = new IdentityRef('steam', self::VICTIM);
        $admin = ['type' => 'steam', 'value' => self::ATTACKER];

        self::assertEquals(
            ['reason' => 'cheats', 'duration' => 600, 'admin' => $admin, 'admin_name' => 'Mod', 'ref' => 's-12'],
            $this->normalize(
                EventNormalizer::BAN_ISSUED,
                [
                    'reason' => 'cheats',
                    'minutes' => 10,
                    'admin' => self::ATTACKER,
                    'admin_name' => 'Mod',
                    'ref' => 's-12',
                ],
                $player,
            ),
        );
        self::assertEquals(
            ['reason' => '', 'duration' => 0],
            $this->normalize(EventNormalizer::BAN_ISSUED, ['admin' => ['junk'], 'duration' => -5], $player),
            'the console issued it: no admin, permanent',
        );
        self::assertEquals(
            ['type' => 'mute', 'reason' => 'mic', 'duration' => 60],
            $this->normalize(
                EventNormalizer::COMMS_ISSUED,
                ['kind' => 'mute', 'reason' => 'mic', 'duration' => 60],
                $player,
            ),
        );
        self::assertEquals(
            ['type' => 'all'],
            $this->normalize(EventNormalizer::COMMS_LIFTED, ['reason' => 'x'], $player),
        );
        self::assertEquals([], $this->normalize(EventNormalizer::BAN_LIFTED, ['duration' => 5], $player));
    }

    public function test_a_world_reset_takes_the_old_spelling_and_drops_wrong_types(): void
    {
        $server = new Server();
        $server->additional = [];
        $normalizer = new EventNormalizer(new LinkIdentity(new PlayerService(new SurfaceRegistry())));

        $out = $normalizer->normalize($server, 'wipes.done', [
            'at' => 1790000000,
            'type' => 'map',
            'map' => 'Procedural Map',
            'size' => '4500',
            'seed' => 12345,
            'blueprints' => 'yes',
            'extra' => 1,
        ]);

        self::assertSame(EventNormalizer::WIPE, $out['type']);
        self::assertSame(
            [
                'at' => '1790000000',
                'type' => 'map',
                'map' => 'Procedural Map',
                'size' => 4500,
                'seed' => '12345',
                'extra' => 1,
            ],
            $out['data'],
        );
        self::assertSame(
            ['blueprints' => true],
            $this->normalize(EventNormalizer::WIPE, ['blueprints' => true, 'size' => -3]),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function normalize(string $type, array $data, ?IdentityRef $subject = null): array
    {
        $server = new Server();
        $server->additional = [];
        $normalizer = new EventNormalizer(new LinkIdentity(new PlayerService(new SurfaceRegistry())));
        $out = $normalizer->normalize($server, $type, $data, $subject);
        self::assertSame($type, $out['type']);

        return $out['data'];
    }
}
