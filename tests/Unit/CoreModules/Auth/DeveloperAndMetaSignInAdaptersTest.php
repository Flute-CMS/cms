<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Adapter\OAuth2;
use Hybridauth\Exception\InvalidApplicationCredentialsException;
use Hybridauth\HttpClient\HttpClientInterface;
use Hybridauth\Provider\Facebook;
use Hybridauth\Provider\GitHub;
use Hybridauth\Provider\GitLab;
use Hybridauth\Provider\Instagram;
use Hybridauth\Provider\LinkedIn;
use Hybridauth\Provider\LinkedInOpenID;
use Hybridauth\Storage\StorageInterface;
use ReflectionClass;

/** GitHub, GitLab, Facebook, Instagram and LinkedIn adapters against canned provider answers. */
final class DeveloperAndMetaSignInAdaptersTest extends FluteTestCase
{
    /** @var list<array{url: string, parameters: array<string, mixed>}> */
    private array $requests = [];

    public function test_the_site_adapters_replace_the_vendor_ones(): void
    {
        foreach ([
            GitHub::class,
            GitLab::class,
            Facebook::class,
            Instagram::class,
            LinkedIn::class,
            LinkedInOpenID::class,
        ] as $class) {
            self::assertStringContainsString(
                '/app/Core/Modules/Auth/Hybrid/',
                (string) ( new ReflectionClass($class) )->getFileName(),
                $class,
            );
        }
    }

    public function test_github_takes_the_verified_primary_address_even_with_a_public_one(): void
    {
        $profile = $this->adapter(GitHub::class, [
            'api.github.com/user/emails' => [
                ['email' => 'old@example.com', 'primary' => false, 'verified' => true],
                ['email' => 'main@example.com', 'primary' => true, 'verified' => true],
            ],
            'api.github.com/user' => [
                'id' => 42,
                'login' => 'octo',
                'name' => '',
                'email' => 'public@example.com',
                'avatar_url' => 'https://avatars.example/42',
                'html_url' => 'https://github.com/octo',
            ],
        ])->getUserProfile();

        self::assertSame(42, $profile->identifier);
        self::assertSame('octo', $profile->displayName);
        self::assertSame('main@example.com', $profile->emailVerified);
        self::assertSame('https://github.com/octo', $profile->profileURL);
    }

    public function test_github_leaves_an_unverified_address_untrusted(): void
    {
        $profile = $this->adapter(GitHub::class, [
            'api.github.com/user/emails' => [['email' => 'main@example.com', 'primary' => true, 'verified' => false]],
            'api.github.com/user' => ['id' => 7, 'login' => 'octo'],
        ])->getUserProfile();

        self::assertSame('main@example.com', $profile->email);
        self::assertSame('', $profile->emailVerified);
    }

    public function test_gitlab_signs_in_through_openid_connect_on_gitlab_com(): void
    {
        $adapter = $this->adapter(GitLab::class, [
            'gitlab.com/oauth/userinfo' => [
                'sub' => '1001',
                'nickname' => 'tanuki',
                'name' => 'Tanuki',
                'email' => 'tanuki@example.com',
                'email_verified' => true,
                'picture' => 'https://gitlab.com/uploads/a.png',
                'profile' => 'https://gitlab.com/tanuki',
            ],
        ]);

        $url = $this->authorizeUrl($adapter);
        self::assertStringStartsWith('https://gitlab.com/oauth/authorize?', $url);
        self::assertSame('openid profile email', $this->query($url)['scope']);

        $profile = $adapter->getUserProfile();
        self::assertSame('1001', $profile->identifier);
        self::assertSame('Tanuki', $profile->displayName);
        self::assertSame('tanuki@example.com', $profile->emailVerified);
        self::assertSame('https://gitlab.com/tanuki', $profile->profileURL);
    }

    public function test_gitlab_uses_a_self_managed_server(): void
    {
        $adapter = $this->adapter(
            GitLab::class,
            ['git.example.com/oauth/userinfo' => ['sub' => '5', 'nickname' => 'dev', 'email_verified' => false]],
            ['base_url' => 'https://git.example.com/'],
        );

        self::assertStringStartsWith('https://git.example.com/oauth/authorize?', $this->authorizeUrl($adapter));

        $profile = $adapter->getUserProfile();
        self::assertSame('dev', $profile->displayName);
        self::assertSame('', $profile->emailVerified);
        self::assertStringStartsWith('https://git.example.com/oauth/userinfo', $this->requests[0]['url']);
    }

    public function test_gitlab_refuses_a_server_address_without_https(): void
    {
        $this->expectException(InvalidApplicationCredentialsException::class);

        $this->adapter(GitLab::class, [], ['base_url' => 'http://git.example.com']);
    }

    public function test_gitlab_server_address_must_be_a_plain_https_url(): void
    {
        self::assertSame('https://git.example.com/sub', GitLab::normalizeBaseUrl(' https://git.example.com/sub/ '));
        self::assertNull(GitLab::normalizeBaseUrl('http://git.example.com'));
        self::assertNull(GitLab::normalizeBaseUrl('https://user:pw@git.example.com'));
        self::assertNull(GitLab::normalizeBaseUrl('https://git.example.com/?a=1'));
        self::assertNull(GitLab::normalizeBaseUrl('git.example.com'));
    }

    public function test_facebook_uses_the_pinned_graph_version_and_signs_the_profile_call(): void
    {
        $adapter = $this->adapter(Facebook::class, [
            'graph.facebook.com/' . Facebook::GRAPH_VERSION . '/me' => [
                'id' => '1234',
                'name' => 'Ann Lee',
                'first_name' => 'Ann',
                'email' => 'ann@example.com',
            ],
        ]);

        self::assertStringStartsWith(
            'https://www.facebook.com/' . Facebook::GRAPH_VERSION . '/dialog/oauth?',
            $this->authorizeUrl($adapter),
        );

        $profile = $adapter->getUserProfile();
        self::assertSame('1234', $profile->identifier);
        self::assertSame('ann@example.com', $profile->emailVerified);
        self::assertSame(
            'https://graph.facebook.com/' . Facebook::GRAPH_VERSION . '/1234/picture?width=200&height=200',
            $profile->photoURL,
        );
        self::assertSame(
            hash_hmac('sha256', 'token', 'secret'),
            $this->requests[0]['parameters']['appsecret_proof'] ?? null,
        );
    }

    public function test_instagram_uses_instagram_login_for_professional_accounts(): void
    {
        $adapter = $this->adapter(Instagram::class, [
            'graph.instagram.com/' . Instagram::GRAPH_VERSION . '/me' => [
                'user_id' => '17841400000000000',
                'username' => 'studio.cs',
                'name' => '',
                'profile_picture_url' => 'https://cdn.example/p.jpg',
            ],
        ]);

        $url = $this->authorizeUrl($adapter);
        self::assertStringStartsWith('https://www.instagram.com/oauth/authorize?', $url);
        self::assertSame('instagram_business_basic', $this->query($url)['scope']);

        $profile = $adapter->getUserProfile();
        self::assertSame('17841400000000000', $profile->identifier);
        self::assertSame('studio.cs', $profile->displayName);
        self::assertSame('https://www.instagram.com/studio.cs/', $profile->profileURL);
        self::assertSame('token', $this->requests[0]['parameters']['access_token'] ?? null);
    }

    public function test_instagram_reads_the_token_from_the_documented_data_wrapper(): void
    {
        $adapter = $this->adapter(Instagram::class, []);
        $method = ( new ReflectionClass(Instagram::class) )->getMethod('validateAccessTokenExchange');

        $method->invoke(
            $adapter,
            (string) json_encode([
                'data' => [[
                    'access_token' => 'IGfresh',
                    'user_id' => '1',
                    'permissions' => 'instagram_business_basic',
                ]],
            ]),
        );

        self::assertSame('IGfresh', $adapter->getAccessToken()['access_token'] ?? null);
        self::assertGreaterThan(time(), (int) ( $adapter->getAccessToken()['expires_at'] ?? 0 ));
    }

    public function test_linkedin_signs_in_with_openid_connect_and_keeps_the_address_a_string(): void
    {
        $adapter = $this->adapter(LinkedIn::class, [
            'api.linkedin.com/v2/userinfo' => [
                'sub' => '782bbtaQ',
                'name' => 'John Doe',
                'given_name' => 'John',
                'family_name' => 'Doe',
                'picture' => 'https://media.licdn.com/p.jpg',
                'email' => 'doe@example.com',
                'email_verified' => true,
            ],
        ]);

        self::assertSame('openid profile email', $this->query($this->authorizeUrl($adapter))['scope']);

        $profile = $adapter->getUserProfile();
        self::assertSame('782bbtaQ', $profile->identifier);
        self::assertSame('John Doe', $profile->displayName);
        self::assertSame('doe@example.com', $profile->emailVerified);
    }

    public function test_linkedin_without_a_verified_address_trusts_none(): void
    {
        $profile = $this->adapter(LinkedInOpenID::class, [
            'api.linkedin.com/v2/userinfo' => ['sub' => 'x1', 'given_name' => 'Jo', 'family_name' => 'Lee'],
        ])->getUserProfile();

        self::assertSame('Jo Lee', $profile->displayName);
        self::assertSame('', $profile->emailVerified);
    }

    /**
     * @template T of OAuth2
     * @param class-string<T> $class
     * @param array<string, mixed> $answers URL fragment => decoded JSON answer; the first fragment found in the URL wins
     * @param array<string, string> $keys
     * @return T
     */
    private function adapter(string $class, array $answers, array $keys = []): OAuth2
    {
        $storage = new class implements StorageInterface {
            /** @var array<string, mixed> */
            private array $data = [];

            public function get($key)
            {
                return $this->data[$key] ?? null;
            }

            public function set($key, $value): void
            {
                $this->data[$key] = $value;
            }

            public function delete($key): void
            {
                unset($this->data[$key]);
            }

            public function deleteMatch($key): void
            {
                foreach (array_keys($this->data) as $name) {
                    if (str_contains($name, $key)) {
                        unset($this->data[$name]);
                    }
                }
            }

            public function clear(): void
            {
                $this->data = [];
            }
        };

        $http = new class($answers) implements HttpClientInterface {
            /** @var list<array{url: string, parameters: array<string, mixed>}> */
            public array $log = [];

            private string $body = '';

            /** @param array<string, mixed> $answers */
            public function __construct(
                private array $answers,
            ) {
            }

            public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
            {
                $this->log[] = ['url' => (string) $uri, 'parameters' => (array) $parameters];
                $this->body = '{}';
                foreach ($this->answers as $fragment => $answer) {
                    if (str_contains((string) strtok((string) $uri, '?'), $fragment)) {
                        $this->body = (string) json_encode($answer);
                        break;
                    }
                }

                return $this->body;
            }

            public function getResponseBody()
            {
                return $this->body;
            }

            public function getResponseHeader()
            {
                return [];
            }

            public function getResponseHttpCode()
            {
                return 200;
            }

            public function getResponseClientError()
            {
                return '';
            }
        };

        $config = [
            'callback' => 'https://site.example/social/Test',
            'keys' => ['id' => 'client', 'secret' => 'secret', ...$keys],
            'tokens' => ['access_token' => 'token', 'expires_at' => time() + 3600],
        ];

        $adapter = new $class($config, $http, $storage);
        $this->requests = &$http->log;

        return $adapter;
    }

    private function authorizeUrl(OAuth2 $adapter): string
    {
        $method = ( new ReflectionClass($adapter) )->getMethod('getAuthorizeUrl');

        return (string) $method->invoke($adapter);
    }

    /** @return array<string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $flat = [];
        foreach ($query as $name => $value) {
            $flat[(string) $name] = is_string($value) ? $value : '';
        }

        return $flat;
    }
}
