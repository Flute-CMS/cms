<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\Modules\Studio\Components\Data\JsonSource;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;
use PHPUnit\Framework\TestCase;

/** The HTTP wire is stubbed; hosts are IP literals, so the real address guard runs without DNS. */
final class JsonSourceTest extends TestCase
{
    private const HOST = 'https://93.184.216.34';

    private const WIDGET = [
        'id' => '81384788765712384',
        'name' => 'Discord API',
        'instant_invite' => null,
        'channels' => [['id' => '1', 'name' => 'General', 'position' => 0]],
        'members' => [
            [
                'id' => '0',
                'username' => 'a<b>',
                'discriminator' => '0000',
                'avatar' => null,
                'status' => 'dnd',
                'avatar_url' => 'https://cdn.discordapp.com/widget-avatars/x/y',
                'game' => ['name' => 'CS2', 'deep' => ['x' => 1]],
                'Bot' => true,
                'roles' => ['a', 'b'],
            ],
            ['id' => '1', 'username' => 'second', 'status' => 'online'],
            ['id' => '2', 'username' => 'third', 'status' => 'idle'],
        ],
        'presence_count' => 16043,
    ];

    /** @var list<string> */
    private array $asked = [];

    protected function setUp(): void
    {
        JsonSource::forget();
    }

    public function test_rows_come_from_the_path_with_the_documents_scalars_as_root_fields(): void
    {
        $sources = $this->sources(self::json(self::WIDGET));
        $rows = $sources->bound('json url=' . self::HOST . '/api/guilds/1/widget.json?a=1&b=x=y rows=members limit=2');

        self::assertSame([self::HOST . '/api/guilds/1/widget.json?a=1&b=x=y'], $this->asked);
        self::assertSame(
            [
                [
                    'id' => '0',
                    'username' => 'a<b>',
                    'discriminator' => '0000',
                    'avatar' => '',
                    'status' => 'dnd',
                    'avatar_url' => 'https://cdn.discordapp.com/widget-avatars/x/y',
                    'game_name' => 'CS2',
                    'bot' => '1',
                    'root_id' => '81384788765712384',
                    'root_name' => 'Discord API',
                    'root_instant_invite' => '',
                    'root_presence_count' => 16043,
                ],
                [
                    'id' => '1',
                    'username' => 'second',
                    'status' => 'online',
                    'root_id' => '81384788765712384',
                    'root_name' => 'Discord API',
                    'root_instant_invite' => '',
                    'root_presence_count' => 16043,
                ],
            ],
            $rows,
        );
    }

    public function test_paths_reach_nested_lists_objects_and_the_document_itself(): void
    {
        $document = ['data' => ['items' => [['T-1' => 'x'], 'plain', 7]], 'total' => 3];

        self::assertSame(
            [['t_1' => 'x', 'root_total' => 3], ['value' => 'plain', 'root_total' => 3]],
            JsonSource::project($document, 'data.items', 2),
        );
        self::assertSame([['total' => 3]], JsonSource::project($document, '', 12));
        self::assertSame([['a' => 1], ['a' => 2]], JsonSource::project([['a' => 1], ['a' => 2]], '', 12));
        self::assertSame(
            [['k' => 'v', 'root_total' => 3]],
            JsonSource::project(['data' => ['k' => 'v'], 'total' => 3], 'data', 12),
        );
        self::assertSame([], JsonSource::project($document, 'data.missing', 12));
        self::assertSame([], JsonSource::project($document, 'total', 12));
        self::assertSame([], JsonSource::project([], '', 12));
    }

    public function test_anything_but_a_small_json_answer_is_empty(): void
    {
        foreach ([
            'html' => self::answer('<html></html>', 'text/html'),
            'not json' => self::answer('{oops', 'application/json'),
            'scalar' => self::answer('42', 'application/json'),
            'oversize' => self::answer('{"a":1}', 'application/json', cut: true),
            'error status' => self::answer('{"message":"Widget Disabled","code":50004}', 'application/json', 403),
            'timeout' => new \RuntimeException('no answer (Operation timed out)'),
        ] as $case => $answer) {
            self::assertSame([], $this->sources($answer)->bound('json url=' . self::HOST . '/' . md5($case)), $case);
        }
    }

    public function test_only_public_https_urls_are_asked(): void
    {
        $sources = $this->sources(self::json(['a' => 1]));

        foreach ([
            '',
            'http://93.184.216.34/x.json',
            'https://127.0.0.1/x.json',
            'https://10.0.0.5/x.json',
            'https://169.254.169.254/latest/meta-data',
            'https://[::1]/x.json',
            'https://localhost/x.json',
            'https://user:pass@93.184.216.34/x.json',
            'ftp://93.184.216.34/x.json',
        ] as $url) {
            self::assertSame([], $sources->rows('json', ['url' => $url]), $url);
        }

        self::assertSame([], $this->asked);
        self::assertSame([], $sources->samples()['json']);
    }

    public function test_a_redirect_is_followed_twice_to_public_https_only(): void
    {
        $to = static fn(string $location): array => self::answer('', '', 302, $location);

        self::assertSame(
            [['a' => 1]],
            $this->sources($to('/b'), $to(self::HOST . '/c'), self::json(['a' => 1]))->bound(
                'json url=' . self::HOST . '/a',
            ),
        );
        self::assertSame([self::HOST . '/a', self::HOST . '/b', self::HOST . '/c'], $this->asked);

        foreach ([
            'private' => [$to('https://192.168.1.1/x')],
            'metadata' => [$to('https://169.254.169.254/x')],
            'plain http' => [$to('http://93.184.216.34/x')],
            'third hop' => [$to('/1'), $to('/2'), $to('/3'), self::json(['a' => 1])],
        ] as $case => $answers) {
            JsonSource::forget();
            $this->asked = [];
            $rows = $this->sources(...$answers)->bound('json url=' . self::HOST . '/r-' . md5($case));

            self::assertSame([], $rows, $case);
            self::assertLessThanOrEqual(3, count($this->asked), $case);
            self::assertSame(
                [],
                array_filter($this->asked, static fn(string $u): bool => !str_starts_with($u, self::HOST)),
                $case,
            );
        }
    }

    public function test_every_hop_is_asked_and_pinned_with_the_host_in_ascii(): void
    {
        if (!function_exists('idn_to_ascii')) {
            self::markTestSkipped('needs the intl extension');
        }

        $wide = 'https://９３.１８４.２１６.３４';
        $answers = [self::answer('', '', 302, $wide . '/b'), self::json(['a' => 1])];
        $wire = [];
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, new JsonSource(static function (
            string $url,
            ?string $pin,
        ) use (&$answers, &$wire): array {
            $wire[] = [$url, $pin];

            return array_shift($answers) ?? throw new \RuntimeException('no more answers');
        }));

        self::assertSame([['a' => 1]], ( new ComponentSources($registry) )->bound('json url=' . $wide . '/a'));
        self::assertSame(
            [
                [self::HOST . '/a', '93.184.216.34:443:93.184.216.34'],
                [self::HOST . '/b', '93.184.216.34:443:93.184.216.34'],
            ],
            $wire,
        );
    }

    public function test_one_request_fetches_a_few_documents_at_most(): void
    {
        $sources = $this->sources(...array_fill(0, 10, self::json(['a' => 1])));
        $got = [];

        for ($i = 0; $i < 7; $i++) {
            $got[] = $sources->bound('json url=' . self::HOST . '/doc-' . $i) !== [];
        }

        self::assertCount(JsonSource::MAX_FETCHES, array_filter($got));
        self::assertCount(JsonSource::MAX_FETCHES, $this->asked);
    }

    public function test_a_failing_or_busy_endpoint_serves_the_last_good_document(): void
    {
        $cache = new class {
            /** @var array<string, mixed> */
            public array $kept = [];

            public function get(string $key): mixed
            {
                return $this->kept[$key] ?? null;
            }

            public function set(string $key, mixed $value, int $ttl): void
            {
                $this->kept[$key] = $value;
            }
        };
        $answers = [self::json(['a' => 1]), new \RuntimeException('down'), self::json(['a' => 2])];
        $source = new JsonSource(function (string $url) use (&$answers): array {
            $this->asked[] = $url;
            $answer = array_shift($answers) ?? throw new \RuntimeException('no more answers');

            return $answer instanceof \Throwable ? throw $answer : $answer;
        }, $cache);
        $rows = static fn(): array => $source->rows(['url' => self::HOST . '/doc'], 5);
        $idle = static function () use ($cache): void {
            $cache->kept = array_filter(
                $cache->kept,
                static fn(string $key): bool => !str_ends_with($key, '.busy'),
                ARRAY_FILTER_USE_KEY,
            );
        };
        $fresh = static fn() => array_values(array_filter(
            array_keys($cache->kept),
            static fn(string $key): bool => !str_ends_with($key, '.last') && !str_ends_with($key, '.busy'),
        ));

        self::assertSame([['a' => 1]], $rows());
        self::assertSame([['a' => 1]], $rows());
        self::assertCount(1, $this->asked, 'cached');

        // The minute is over and the endpoint is down: the last good document stays up, asked once.
        unset($cache->kept[$fresh()[0]]);
        $idle();
        self::assertSame([['a' => 1]], $rows());
        self::assertSame([['a' => 1]], $rows());
        self::assertCount(2, $this->asked);

        // Another request is already asking: this one does not queue behind the same slow endpoint.
        unset($cache->kept[$fresh()[0]]);
        self::assertSame([['a' => 1]], $rows());
        self::assertCount(2, $this->asked);

        $idle();
        self::assertSame([['a' => 2]], $rows());
        self::assertCount(3, $this->asked);
    }

    public function test_a_block_reads_rows_in_the_loop_and_root_fields_around_it(): void
    {
        $store = new ComponentStore(
            new SiteLayers(SiteDatabase::make(), new LayerJournal(false)),
            $this->sources(self::json(self::WIDGET)),
        );
        $html = $store->render([
            'component' => 'dc',
            'source' => 'json url=' . self::HOST . '/w.json rows=members limit=2',
            'items' => [['username' => 'Static']],
        ], [
            'dc' => [
                'label' => 'Discord',
                'html' =>
                    '<div><h3>{{root_name}}</h3><b>{{root_presence_count}}</b>'
                        . '<ul>{{#items}}<li><img src="{{avatar_url}}" alt="">{{username}} {{status}}</li>{{/items}}</ul></div>',
                'css' => '',
                'fields' => [],
            ],
        ]);

        self::assertStringContainsString('<h3>Discord API</h3><b>16043</b>', $html);
        self::assertStringContainsString('a&lt;b&gt; dnd', $html);
        self::assertStringContainsString('second online', $html);
        self::assertStringNotContainsString('third', $html);
        self::assertStringNotContainsString('Static', $html);
    }

    public function test_rows_of_a_json_source_are_announced_as_outside_content_and_site_data_is_not(): void
    {
        $reads = 0;
        \Flute\Core\Ai\OutsideContent::listen(static function () use (&$reads): void {
            $reads++;
        });

        try {
            $sources = $this->sources(self::json(['a' => 1]));
            self::assertNotSame([], $sources->bound('json url=' . self::HOST . '/doc'));
            self::assertSame(1, $reads, 'the assistant hears of every JSON read (it taints the dialog)');

            $sources->bound('servers limit=2');
            self::assertSame(1, $reads, 'site data is not outside content');
        } finally {
            \Flute\Core\Ai\OutsideContent::listen(null);
        }
    }

    public function test_a_json_binding_is_found_in_stored_drafts(): void
    {
        $doc = static fn(array $props): string => (string) json_encode([
            'sections' => [['type' => 'studio.component', 'props' => $props]],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        self::assertTrue(JsonSource::boundIn($doc(['source' => 'json url=https://api.example.com/x path=items'])));
        self::assertTrue(JsonSource::boundIn($doc(['fields' => [['slot' => 'source', 'default' => ' json url=x']]])));
        self::assertFalse(JsonSource::boundIn($doc(['source' => 'servers game=730', 'title' => 'json url=x'])));
        self::assertFalse(JsonSource::boundIn($doc(['source' => 'jsonish'])));
    }

    /** @param array<string, mixed>|\Throwable ...$answers one per hop, in order */
    private function sources(array|\Throwable ...$answers): ComponentSources
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, new JsonSource(function (string $url) use (
            &$answers,
        ): array {
            $this->asked[] = $url;
            $answer = array_shift($answers) ?? throw new \RuntimeException('no more answers');

            return $answer instanceof \Throwable ? throw $answer : $answer;
        }));

        return new ComponentSources($registry);
    }

    /** @param array<array-key, mixed> $document */
    private static function json(array $document): array
    {
        return self::answer((string) json_encode($document), 'application/json; charset=utf-8');
    }

    /** @return array{status: int, type: string, location: string, body: string, cut: bool} */
    private static function answer(
        string $body,
        string $type,
        int $status = 200,
        string $location = '',
        bool $cut = false,
    ): array {
        return ['status' => $status, 'type' => $type, 'location' => $location, 'body' => $body, 'cut' => $cut];
    }
}
