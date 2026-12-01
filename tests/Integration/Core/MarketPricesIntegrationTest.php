<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Authorization\Audiences;
use Flute\Core\Authorization\Contracts\AudienceSource;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\Market\Events\MarketPricesUpdated;
use Flute\Core\Integrations\Market\MarketPriceRefresh;
use Flute\Core\Integrations\Market\MarketPrices;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MarketPricesIntegrationTest extends IntegrationTestCase
{
    /** A game id of its own per run: the transport's cache outlives the process. */
    private int $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->game = random_int(900000, 999999);
    }

    protected function tearDown(): void
    {
        try {
            db()->delete('market_prices')->where('app_id', $this->game)->run();
        } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause
            // The app never booted.
        }
        parent::tearDown();
    }

    public function test_a_bulk_answer_replaces_the_game_copy_and_announces_it(): void
    {
        $app = $this->bootApp('/');
        config()->set('market.source', 'skinport');
        config()->set('market.currency', 'EUR');
        $fired = [];
        events()->addListener(MarketPricesUpdated::NAME, static function (MarketPricesUpdated $e) use (&$fired): void {
            $fired[] = $e->appId;
        });
        $prices = $app->get(MarketPrices::class);
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                [
                    'market_hash_name' => 'AK-47 | Redline (Field-Tested)',
                    'min_price' => 18.39,
                    'suggested_price' => 25.4,
                    'quantity' => 60,
                ],
                ['market_hash_name' => '★ Karambit', 'min_price' => null, 'suggested_price' => 812.83, 'quantity' => 5],
                [
                    'market_hash_name' => 'Sticker | Nobody',
                    'min_price' => null,
                    'suggested_price' => null,
                    'quantity' => 0,
                ],
            ], JSON_UNESCAPED_UNICODE)),
            new Response(
                200,
                [],
                '[{"market_hash_name":"AK-47 | Redline (Field-Tested)","min_price":20,"quantity":1}]',
            ),
        ]);
        $refresh = new MarketPriceRefresh($prices, $app->get(ExternalApi::class), ['handler' => $mock]);

        self::assertSame(3, $refresh->run($this->game), 'a repeated name is stored once, at its cheapest');
        self::assertEqualsCanonicalizing(
            ['AK-47 | Redline (Field-Tested)' => 1839, '★ Karambit' => 81283],
            $prices->prices($this->game, [
                'AK-47 | Redline (Field-Tested)',
                '★ Karambit',
                'Sticker | Nobody',
                'Unknown',
            ]),
        );
        self::assertLessThan(
            60,
            abs(time() - (int) $prices->updatedAt($this->game)?->getTimestamp()),
            'read back in the zone it was written in',
        );
        self::assertSame([$this->game], $fired);

        self::assertSame(1, $refresh->run($this->game));
        self::assertSame(
            ['AK-47 | Redline (Field-Tested)' => 2000],
            $prices->all($this->game),
            'the copy is replaced whole',
        );

        config()->set('market.currency', 'USD');
        self::assertSame([], $prices->all($this->game), 'another currency has no prices yet');
        config()->set('market.enabled', false);
        self::assertNull($prices->updatedAt($this->game));
    }

    public function test_steam_asks_only_demanded_names_within_the_run_budget_and_parses_the_text(): void
    {
        $app = $this->bootApp('/');
        config()->set('market.source', 'steam');
        config()->set('market.currency', 'RUB');
        config()->set('market.steam_per_run', 2);
        // A site east of UTC: the database keeps UTC, a name asked a moment ago is not stale.
        date_default_timezone_set('Asia/Tokyo');
        $prices = new MarketPrices();
        $prices->demand($this->game, static fn(): array => ['A', 'B', 'C']);
        $registry = new ExternalApiRegistry();
        MarketPriceRefresh::register($registry);
        $mock = new MockHandler([
            new Response(200, [], '{"success":true,"lowest_price":"2660,07 руб.","volume":"81"}'),
            new Response(200, [], '{"success":true}'),
            new Response(200, [], '{"success":true,"median_price":"10 руб."}'),
        ]);
        $refresh = new MarketPriceRefresh($prices, new ExternalApi($registry, handler: $mock));

        self::assertSame(2, $refresh->run($this->game));
        self::assertCount(1, $mock, 'two names per run');
        self::assertSame(
            ['A' => 266007],
            $prices->prices($this->game, ['A', 'B', 'C']),
            'an unlisted name keeps no price',
        );

        self::assertSame(1, $refresh->run($this->game), 'the next run asks the name never asked');
        self::assertSame(['A' => 266007, 'C' => 1000], $prices->all($this->game));
    }

    public function test_a_name_longer_than_the_column_is_stored_once_and_not_asked_again(): void
    {
        $this->bootApp('/');
        config()->set('market.source', 'steam');
        config()->set('market.currency', 'RUB');
        $long = str_repeat('x', 200);
        $prices = new MarketPrices();
        $prices->demand($this->game, static fn(): array => [$long]);
        $registry = new ExternalApiRegistry();
        MarketPriceRefresh::register($registry);
        $mock = new MockHandler([
            new Response(200, [], '{"success":true,"median_price":"10 руб."}'),
            new Response(200, [], '{"success":true,"median_price":"10 руб."}'),
        ]);
        $refresh = new MarketPriceRefresh($prices, new ExternalApi($registry, handler: $mock));

        self::assertSame(1, $refresh->run($this->game));
        self::assertSame(0, $refresh->run($this->game), 'a fresh row is not stale');
        self::assertCount(1, db()->select()->from('market_prices')->where('app_id', $this->game));
    }

    public function test_a_module_source_adds_groups_and_the_account_gets_its_best_level(): void
    {
        $app = $this->bootApp('/');
        $audiences = $app->get(Audiences::class);
        $audiences->add(new class implements AudienceSource {
            public function prefix(): string
            {
                return 'test';
            }

            public function label(): string
            {
                return 'tier';
            }

            public function groups(): array
            {
                return ['gold' => 'Gold', 'twin' => 'Gold'];
            }

            public function of(User $user): array
            {
                return ['gold'];
            }
        });
        $user = new User();
        $user->id = 987654;

        self::assertSame('Gold', $audiences->groups()['test:gold']);
        self::assertSame(
            'Gold · tier',
            $audiences->groups()['test:twin'],
            'a label taken by another group names its kind',
        );
        self::assertSame(['all', 'test:gold'], $audiences->of($user));
        self::assertSame(5, $audiences->level($user, ['all' => 1, 'test:gold' => 5]));
        self::assertSame([], $audiences->offers($user, ['all' => 1, 'test:gold' => 5]));
        $role = Role::query()->fetchOne();
        self::assertInstanceOf(Role::class, $role);
        $offers = $audiences->offers($user, ['all' => 1, 'role:' . $role->id => 7]);
        self::assertSame(
            ['level' => 7, 'key' => 'role:' . $role->id, 'label' => (string) $role->name],
            $offers[0] ?? null,
        );
    }
}
