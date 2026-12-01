<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\Panels\FastClient;
use Flute\Core\Modules\Installer\Services\Panels\HestiaClient;
use Flute\Core\Modules\Installer\Services\Panels\PanelRefused;
use Flute\Core\Modules\Installer\Services\Panels\PleskClient;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * Fixtures are answers recorded from live HestiaCP, FASTPANEL and Plesk installs.
 */
final class PanelClientsTest extends FluteTestCase
{
    /** @var list<array{request: \Psr\Http\Message\RequestInterface, options: array<string, mixed>}> */
    private array $sent = [];

    public function test_hestia_names_the_database_after_the_account_and_sends_the_bare_name(): void
    {
        $client = new HestiaClient('127.0.0.1:8083', 'admin', 'pw', $this->http(new Response(200, [], '0')));

        $db = $client->database('arena/site.ru', 'flute', 'secret');

        self::assertSame('arena_flute', $db['database']);
        self::assertSame('arena_flute', $db['username']);
        parse_str((string) $this->sent[0]['request']->getBody(), $form);
        self::assertSame(['admin', 'pw', 'v-add-database', 'arena', 'flute'], [
            $form['user'],
            $form['password'],
            $form['cmd'],
            $form['arg1'],
            $form['arg2'],
        ]);
    }

    public function test_hestia_takes_a_pasted_access_key_in_place_of_the_password(): void
    {
        $key = str_repeat('a', 20) . ':' . str_repeat('B', 40);
        $client = new HestiaClient('127.0.0.1:8083', 'admin', $key, $this->http(new Response(200, [], '0')));

        $client->database('arena/site.ru', 'flute', 'secret');

        parse_str((string) $this->sent[0]['request']->getBody(), $form);
        self::assertSame($key, $form['hash']);
        self::assertArrayNotHasKey('password', $form);
    }

    public function test_hestia_exit_codes_become_reasons(): void
    {
        foreach ([
            '4' => 'exists',
            '8' => 'limit',
            '9' => 'auth',
            '10' => 'hestia_blocked',
            '77' => 'unknown',
        ] as $code => $reason) {
            $client = new HestiaClient(
                '127.0.0.1:8083',
                'admin',
                'pw',
                $this->http(new Response(200, [], (string) $code)),
            );

            try {
                $client->database('arena/site.ru', 'flute', 'secret');
                self::fail('exit ' . $code . ' passed');
            } catch (PanelRefused $e) {
                self::assertSame($reason, $e->reason);
            }
        }
    }

    public function test_hestia_does_not_add_a_job_that_is_already_there(): void
    {
        $jobs = json_encode(['1' => [
            'CMD' => '/usr/bin/php8.3 /home/arena/web/site.ru/flute cron:run >/dev/null 2>&1',
        ]]);
        $client = new HestiaClient('127.0.0.1:8083', 'admin', 'pw', $this->http(new Response(200, [], (string) $jobs)));

        self::assertFalse($client->cron('arena/site.ru', '/usr/bin/php8.3 /home/arena/web/site.ru/flute cron:run'));
        self::assertCount(1, $this->sent);
    }

    public function test_fastpanel_signs_in_once_and_makes_the_database_in_the_site_owners_name(): void
    {
        $client = new FastClient(
            '127.0.0.1:8888',
            'bob',
            'pw',
            '8.3',
            $this->http(
                self::json(200, ['token' => 'T', 'two_factor_authorization' => false]),
                self::json(200, ['data' => [['id' => 4, 'type' => 'mysql', 'local' => true]]]),
                self::json(200, ['data' => ['owner' => ['id' => 9]]]),
                self::json(200, ['data' => ['id' => 2, 'action' => 'CREATING']]),
                self::json(200, ['data' => [['id' => 2, 'action' => null]]]),
            ),
        );

        $db = $client->database('7', 'flute', 'secret');

        self::assertSame(['flute', 'flute', 'localhost', '3306'], array_values($db));
        self::assertSame('/login', $this->sent[0]['request']->getUri()->getPath());
        self::assertSame('Bearer T', $this->sent[1]['request']->getHeaderLine('Authorization'));
        $made = json_decode((string) $this->sent[3]['request']->getBody(), true);
        self::assertSame([4, 9, 'flute'], [$made['server_id'], $made['owner_id'], $made['user']['login']]);
    }

    public function test_fastpanel_refusals_become_reasons(): void
    {
        $cases = [
            'auth' => [self::json(401, ['code' => 401, 'message' => 'Incorrect Username / Password'])],
            'twofa' => [self::json(200, ['token' => 'T', 'two_factor_authorization' => true])],
            'rights' => [self::json(200, ['token' => 'T']), new Response(403)],
        ];

        foreach ($cases as $reason => $answers) {
            try {
                ( new FastClient('127.0.0.1:8888', 'bob', 'pw', '8.3', $this->http(...$answers)) )->extensions([
                    'intl',
                ]);
                self::fail($reason . ' passed');
            } catch (PanelRefused $e) {
                self::assertSame($reason, $e->reason);
            }
        }
    }

    public function test_fastpanel_finds_a_module_by_package_or_by_name_and_leaves_the_unknown_ones(): void
    {
        $client = new FastClient(
            '127.0.0.1:8888',
            'bob',
            'pw',
            '8.3',
            $this->http(
                self::json(200, ['token' => 'T']),
                self::json(200, [
                    'data' => [
                        ['id' => 31, 'name' => 'php8.3-intl', 'installed' => false, 'action' => null],
                        ['id' => 32, 'name' => 'php8.3-mysql', 'installed' => true, 'action' => null],
                        ['id' => 33, 'name' => 'gmp', 'installed' => false, 'action' => null],
                    ],
                ]),
                self::json(200, ['data' => ['action' => 'INSTALL']]),
                self::json(200, ['data' => ['action' => 'INSTALL']]),
            ),
        );

        self::assertSame(['imagick'], $client->extensions(['intl', 'pdo_mysql', 'gmp', 'imagick']));
        self::assertSame('/api/php/modules/version/83', $this->sent[1]['request']->getUri()->getPath());
        self::assertSame('/api/php/modules/31/install', $this->sent[2]['request']->getUri()->getPath());
        self::assertSame('/api/php/modules/33/install', $this->sent[3]['request']->getUri()->getPath());
    }

    public function test_plesk_tells_a_key_from_a_password_and_never_asks_twice_after_a_401(): void
    {
        $key = '0a1b2c3d-0000-4000-8000-00000000abcd';
        ( new PleskClient('127.0.0.1:8443', 'admin', $key, '8.4.1', $this->http(self::json(200, []))) )->sites();
        self::assertSame($key, $this->sent[0]['request']->getHeaderLine('X-API-Key'));

        try {
            ( new PleskClient('127.0.0.1:8443', 'admin', 'pw', '8.4.1', $this->http(new Response(401))) )->sites();
            self::fail('a 401 passed');
        } catch (PanelRefused $e) {
            self::assertSame('auth', $e->reason);
        }

        self::assertCount(1, $this->sent);
        self::assertStringStartsWith('Basic ', $this->sent[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_plesk_schedules_a_php_task_by_a_path_inside_the_subscription(): void
    {
        $client = new PleskClient(
            '127.0.0.1:8443',
            'admin',
            'pw',
            '8.4.26',
            $this->http(
                self::json(200, ['code' => 0, 'stdout' => '[]', 'stderr' => '']),
                self::json(200, ['code' => 0, 'stdout' => '{"id":19}', 'stderr' => '']),
            ),
        );

        self::assertTrue($client->cron(
            'site.ru',
            '/opt/plesk/php/8.4/bin/php /var/www/vhosts/site.ru/httpdocs/flute cron:run',
        ));

        $params = json_decode((string) $this->sent[1]['request']->getBody(), true)['params'];
        self::assertSame('httpdocs/flute', $params[array_search('-command', $params, true) + 1]);
        self::assertSame('cron:run', $params[array_search('-arguments', $params, true) + 1]);
        self::assertSame('8.4.26', $params[array_search('-php', $params, true) + 1]);
    }

    public function test_plesk_refusals_become_reasons(): void
    {
        $cases = [
            'exists' => self::json(409, ['code' => 1007, 'message' => 'Database with requested name already exists']),
            'limit' => self::json(403, ['code' => 1024, 'message' => 'no resources left']),
            'rights' => self::json(403, ['code' => 0, 'message' => 'Permission denied']),
        ];

        foreach ($cases as $reason => $answer) {
            try {
                ( new PleskClient('127.0.0.1:8443', 'admin', 'pw', '8.4.1', $this->http($answer)) )->database(
                    'site.ru',
                    'flute',
                    'secret',
                );
                self::fail($reason . ' passed');
            } catch (PanelRefused $e) {
                self::assertSame($reason, $e->reason);
            }
        }
    }

    public function test_plesk_tells_this_site_s_task_from_a_neighbour_s(): void
    {
        $line = '/opt/plesk/php/8.4/bin/php /var/www/vhosts/site.ru/httpdocs/flute cron:run';
        $task = static fn(string $command): Response => self::json(200, [
            'code' => 0,
            'stdout' => json_encode([['id' => 21, 'type' => 'php', 'command' => $command, 'arguments' => 'cron:run']]),
            'stderr' => '',
        ]);

        $client = new PleskClient('127.0.0.1:8443', 'admin', 'pw', '8.4.26', $this->http($task('httpdocs/flute')));
        self::assertFalse($client->cron('site.ru', $line));
        self::assertCount(1, $this->sent);

        $client = new PleskClient(
            '127.0.0.1:8443',
            'admin',
            'pw',
            '8.4.26',
            $this->http(
                $task('shop.site.ru/flute'),
                self::json(200, ['code' => 0, 'stdout' => '{"id":22}', 'stderr' => '']),
            ),
        );
        self::assertTrue($client->cron('site.ru', $line));
        self::assertCount(2, $this->sent);
    }

    public function test_fastpanel_does_not_add_a_job_it_already_lists(): void
    {
        $line = '/usr/bin/php8.3 /var/www/bob/data/www/site.ru/flute cron:run';
        $client = new FastClient(
            '127.0.0.1:8888',
            'bob',
            'pw',
            '8.3',
            $this->http(
                self::json(200, ['token' => 'T']),
                self::json(200, ['data' => [['id' => 3, 'command' => $line]]]),
            ),
        );

        self::assertFalse($client->cron('7', $line));
        self::assertCount(2, $this->sent);
    }

    public function test_a_panel_call_never_follows_a_redirect(): void
    {
        ( new HestiaClient('127.0.0.1:8083', 'admin', 'pw', $this->http(new Response(200, [], '0'))) )->database(
            'arena/site.ru',
            'flute',
            'secret',
        );
        self::assertFalse($this->sent[0]['options']['allow_redirects']);

        ( new PleskClient('127.0.0.1:8443', 'admin', 'pw', '8.4.1', $this->http(self::json(200, []))) )->sites();
        self::assertFalse($this->sent[0]['options']['allow_redirects']);

        ( new FastClient(
            '127.0.0.1:8888',
            'bob',
            'pw',
            '8.3',
            $this->http(self::json(200, ['token' => 'T']), self::json(200, ['data' => []])),
        ) )->extensions(['intl']);
        self::assertFalse($this->sent[0]['options']['allow_redirects']);
        self::assertFalse($this->sent[1]['options']['allow_redirects']);
    }

    public function test_hestia_words_in_place_of_a_list_are_a_refusal_not_an_empty_list(): void
    {
        $client = new HestiaClient('127.0.0.1:8083', 'admin', 'pw', $this->http(new Response(200, [], 'Error: nope')));

        $this->expectException(PanelRefused::class);
        $client->cron('arena/site.ru', '/usr/bin/php8.3 /home/arena/web/site.ru/flute cron:run');
    }

    public function test_plesk_takes_back_a_database_it_could_not_give_a_user(): void
    {
        $client = new PleskClient(
            '127.0.0.1:8443',
            'admin',
            'pw',
            '8.4.1',
            $this->http(
                self::json(201, ['id' => 7, 'server_id' => 1]),
                self::json(403, ['code' => 0]),
                self::json(200, []),
            ),
        );

        try {
            $client->database('site.ru', 'flute', 'secret');
            self::fail('a database without a user passed');
        } catch (PanelRefused $e) {
            self::assertSame('rights', $e->reason);
        }

        self::assertSame('DELETE', $this->sent[2]['request']->getMethod());
        self::assertSame('/api/v2/databases/7', $this->sent[2]['request']->getUri()->getPath());
    }

    private function http(Response ...$answers): Client
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));

        return new Client(['handler' => $stack]);
    }

    /** @param array<mixed> $body */
    private static function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }
}
