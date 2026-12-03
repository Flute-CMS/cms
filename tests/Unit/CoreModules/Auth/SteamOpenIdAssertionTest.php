<?php

declare(strict_types = 1);

namespace Hybridauth\Provider {
    if (!function_exists(__NAMESPACE__ . '\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\logs')) {
        function logs(): object
        {
            return new class {
                public function error(mixed $error): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Tests\Support\FluteTestCase;
    use Hybridauth\Exception\UnexpectedApiResponseException;
    use Hybridauth\HttpClient\HttpClientInterface;
    use Hybridauth\Provider\HttpsSteam;
    use Hybridauth\Storage\StorageImpl;
    use RuntimeException;

    final class SteamOpenIdAssertionTest extends FluteTestCase
    {
        private const STEAM_ID = '76561197960435530';

        private const CALLBACK = 'https://flute.test/social/HttpsSteam?fs_state=s1';

        /** @var list<array{string, string, array<string, string>}> */
        private array $requests = [];

        private string $verdict = "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n";

        protected function setUp(): void
        {
            parent::setUp();

            require_once $this->projectPath('app/Core/Modules/Auth/Hybrid/HttpsSteam.php');
            $_SERVER['HTTPS'] = 'on';
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/social/HttpsSteam?fs_state=s1&openid.mode=id_res';
        }

        protected function tearDown(): void
        {
            unset($_SERVER['HTTPS'], $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
            $_GET = [];

            parent::tearDown();
        }

        public function test_a_claimed_id_on_a_foreign_host_is_refused_without_any_request(): void
        {
            $this->expectRejected([
                'openid_claimed_id' => 'http://127.0.0.1:9/op',
                'openid_identity' => 'http://127.0.0.1:9/op',
            ]);
        }

        public function test_an_identifier_that_only_contains_the_steam_prefix_is_refused(): void
        {
            $id = 'http://127.0.0.1:9/?https://steamcommunity.com/openid/id/' . self::STEAM_ID;

            $this->expectRejected(['openid_claimed_id' => $id, 'openid_identity' => $id]);
        }

        public function test_a_foreign_op_endpoint_is_refused(): void
        {
            $this->expectRejected(['openid_op_endpoint' => 'http://127.0.0.1:9/op']);
        }

        public function test_an_assertion_with_identity_left_unsigned_is_refused(): void
        {
            $this->expectRejected([
                'openid_signed' => 'signed,op_endpoint,claimed_id,return_to,response_nonce,assoc_handle',
            ]);
        }

        public function test_a_valid_assertion_is_checked_once_at_the_official_endpoint(): void
        {
            $profile = $this->finish([]);

            self::assertSame(self::STEAM_ID, $profile->identifier);
            [$uri, $method, $params] = $this->requests[0];
            self::assertSame(['https://steamcommunity.com/openid/login', 'POST'], [$uri, $method]);
            self::assertSame('check_authentication', $params['openid.mode']);
            self::assertSame('https://steamcommunity.com/openid/id/' . self::STEAM_ID, $params['openid.claimed_id']);
            self::assertSame('sig', $params['openid.sig']);
        }

        public function test_a_signature_steam_does_not_confirm_is_refused(): void
        {
            $this->verdict = "ns:http://specs.openid.net/auth/2.0\nis_valid:false\n";

            try {
                $this->finish([]);
                self::fail('A rejected signature must not sign in.');
            } catch (UnexpectedApiResponseException) {
                self::assertCount(1, $this->requests);
            }
        }

        /** @param array<string, string> $override */
        private function expectRejected(array $override): void
        {
            try {
                $this->finish($override);
                self::fail('The forged assertion must be refused.');
            } catch (UnexpectedApiResponseException) {
                self::assertSame([], $this->requests);
            }
        }

        /** @param array<string, string> $override */
        private function finish(array $override): \Hybridauth\User\Profile
        {
            $claimed = 'https://steamcommunity.com/openid/id/' . self::STEAM_ID;
            $_GET = array_merge([
                'fs_state' => 's1',
                'openid_ns' => 'http://specs.openid.net/auth/2.0',
                'openid_mode' => 'id_res',
                'openid_op_endpoint' => 'https://steamcommunity.com/openid/login',
                'openid_claimed_id' => $claimed,
                'openid_identity' => $claimed,
                'openid_return_to' => self::CALLBACK,
                'openid_response_nonce' => '2026-10-17T00:00:00Zabc',
                'openid_assoc_handle' => '1234567890',
                'openid_signed' => 'signed,op_endpoint,claimed_id,identity,return_to,response_nonce,assoc_handle',
                'openid_sig' => 'sig',
            ], $override);
            // @mago-expect lint:no-request-variable
            $_REQUEST = $_GET;

            $storage = new StorageImpl();
            $storage->set('HttpsSteam.openid_state', 's1');
            $adapter = new HttpsSteam(
                ['callback' => 'https://flute.test/social/HttpsSteam', 'keys' => []],
                $this->client(),
                $storage,
            );
            $adapter->authenticate();

            return $adapter->getUserProfile();
        }

        private function client(): HttpClientInterface
        {
            return new class($this->requests, $this->verdict) implements HttpClientInterface {
                private int $code = 0;

                /** @param list<array{string, string, array<string, string>}> $requests */
                public function __construct(
                    private array &$requests,
                    private readonly string $verdict,
                ) {
                }

                public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
                {
                    if (str_starts_with((string) $uri, 'https://steamcommunity.com/profiles/')) {
                        throw new RuntimeException('offline');
                    }

                    $this->requests[] = [(string) $uri, (string) $method, $parameters];
                    $this->code = 200;

                    return $this->verdict;
                }

                public function getResponseBody()
                {
                    return '';
                }

                public function getResponseHttpCode()
                {
                    return $this->code;
                }

                public function getResponseClientError()
                {
                    return '';
                }

                public function getResponseHeader()
                {
                    return [];
                }
            };
        }
    }
}
