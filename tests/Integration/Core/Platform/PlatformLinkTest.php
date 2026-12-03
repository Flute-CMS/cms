<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Platform\AiState;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Cloud\CloudCallbackValidator;
use Flute\Core\Platform\Exceptions\PlatformAuthException;
use Flute\Core\Platform\Http\PingController;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Platform\Storage\CloudCredentialStore;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Queue\QueueService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\RequestInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlatformLinkTest extends IntegrationTestCase
{
    private const INSTALLATION = 'inst-link-test';

    private const PINNED_KID = 'pinned-1';

    private const LEARNED_KID = 'learned-1';

    /** @var non-empty-string */
    private string $pinned;

    /** @var non-empty-string */
    private string $learned;

    private string $firstSecret;

    private MockHandler $platform;

    /** @var list<RequestInterface> */
    private array $sent = [];

    private array $siteRows = [];

    private PlatformInstallationStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $this->pinned = sodium_crypto_sign_keypair();
        $this->learned = sodium_crypto_sign_keypair();
        $this->firstSecret = bin2hex(random_bytes(32));
        config()->set('platform.api_base_url', 'https://platform.test');
        config()->set('platform.entitlement_keys', [
            self::PINNED_KID => base64_encode(sodium_crypto_sign_publickey($this->pinned)),
        ]);

        // The test database is a copy of the dev site, which may hold its own link row.
        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        $this->store = new PlatformInstallationStore();
        $this->store->clear();
        app(CloudCredentialStore::class)->clear();

        $this->platform = new MockHandler();
        $stack = HandlerStack::create($this->platform);
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->sent[] = $request;

            return $request;
        }));
        $container = app()->getContainer();
        $container->set(PlatformInstallationStore::class, $this->store);
        $container->set(
            PlatformClient::class,
            new PlatformClient(new Client(['handler' => $stack, 'http_errors' => false]), static fn(int $ms) => null),
        );
    }

    protected function tearDown(): void
    {
        $this->store->clear();
        app(CloudCredentialStore::class)->clear();
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        parent::tearDown();
    }

    public function test_connect_stores_the_link_and_the_verified_entitlements(): void
    {
        $this->connect();

        self::assertTrue($this->store->isActivated());
        self::assertSame(self::INSTALLATION, $this->store->installationId());
        self::assertSame('installation-token', $this->store->installationToken());

        $entitlements = new ModuleEntitlements($this->store);
        self::assertTrue($entitlements->for('example')->licensed);
        self::assertFalse($entitlements->for('other')->licensed);
        $ai = $entitlements->ai();
        self::assertNotNull($ai);
        self::assertSame(AiState::Warn, $ai->state);
        self::assertSame(42.5, $ai->usedPct);
        self::assertSame('https://cabinet.test/topup', $ai->topupUrl);
        self::assertSame('fck_one', app(CloudCredentialStore::class)->keyId());
    }

    public function test_a_retried_sync_keeps_its_idempotency_key_and_rotates_the_cloud_key(): void
    {
        $sync = $this->connect();
        $secret = bin2hex(random_bytes(32));
        $this->platform->append(new Response(503), $this->json([
            'entitlements' => $this->envelope(2, $this->learned, self::LEARNED_KID),
            'cloud_rotation' => ['key_id' => 'fck_two', 'full_key' => 'flt_live_x_z', 'hmac_secret' => $secret],
        ]));

        $sync->sync(force: true);

        [, $failed, $retried] = $this->sent;
        self::assertSame('/v2/installations/sync', $retried->getUri()->getPath());
        self::assertNotSame('', $failed->getHeaderLine('Idempotency-Key'));
        self::assertSame($failed->getHeaderLine('Idempotency-Key'), $retried->getHeaderLine('Idempotency-Key'));
        self::assertSame(2, $this->store->entitlementSeq(), 'Signed by the key learned at connect.');
        self::assertNull($this->store->lastError());

        $credentials = app(CloudCredentialStore::class);
        self::assertSame('fck_two', $credentials->keyId());
        self::assertSame(['fck_two' => $secret, 'fck_one' => $this->firstSecret], $credentials->validationSecrets());
    }

    public function test_a_rolled_back_or_forged_envelope_keeps_the_stored_payload(): void
    {
        $sync = $this->connect(seq: 2);
        $forger = sodium_crypto_sign_keypair();
        $this->platform->append(
            $this->json(['entitlements' => $this->envelope(1, $this->pinned, self::PINNED_KID)]),
            $this->json(['entitlements' => $this->envelope(3, $forger, self::PINNED_KID)]),
        );

        $sync->sync(force: true);
        self::assertSame('entitlements.rollback', $this->store->lastError());
        self::assertSame(2, $this->store->entitlementSeq());

        $sync->sync(force: true);
        self::assertSame('entitlements.bad_signature', $this->store->lastError());
        self::assertSame(2, $this->store->entitlementSeq());
        self::assertTrue(( new ModuleEntitlements($this->store) )->for('example')->licensed);
    }

    public function test_ping_is_accepted_only_with_the_active_secret(): void
    {
        $this->connect();

        self::assertSame(202, $this->ping($this->firstSecret)->getStatusCode());
        self::assertSame(401, $this->ping(bin2hex(random_bytes(32)))->getStatusCode());
    }

    public function test_only_a_revocation_drops_the_credentials(): void
    {
        $sync = $this->connect();
        $this->platform->append(
            new Response(401, [], '{"code":"auth.unauthorized"}'),
            new Response(401, [], '{"code":"installation.revoked"}'),
        );

        self::assertSame('auth.unauthorized', $this->refusedSync($sync));
        self::assertSame('auth.unauthorized', $this->store->lastError());
        self::assertTrue($this->store->isActivated());
        self::assertSame('installation-token', $this->store->installationToken());
        self::assertSame('fck_one', app(CloudCredentialStore::class)->keyId());

        self::assertSame('installation.revoked', $this->refusedSync($sync));
        self::assertTrue($this->store->isRevoked());
        self::assertFalse($this->store->isActivated());
        self::assertNull($this->store->installationToken());
        self::assertSame([], app(CloudCredentialStore::class)->validationSecrets());
    }

    private function connect(int $seq = 1): PlatformSyncService
    {
        $this->platform->append($this->json([
            'installation_token' => 'installation-token',
            'installation' => [
                'id' => self::INSTALLATION,
                'site_public_id' => 'site-link-test',
                'canonical_domain' => 'link.test',
            ],
            'cloud' => ['key_id' => 'fck_one', 'full_key' => 'flt_live_x_y', 'hmac_secret' => $this->firstSecret],
            'entitlements' => $this->envelope($seq, $this->pinned, self::PINNED_KID),
            'platform_keys' => [[
                'kid' => self::LEARNED_KID,
                'ed25519_pub_b64' => base64_encode(sodium_crypto_sign_publickey($this->learned)),
            ]],
        ]));

        $sync = new PlatformSyncService();
        $sync->connect('code', 'verifier', 'https://site.test/admin/platform/callback');

        return $sync;
    }

    /** @param non-empty-string $keypair */
    private function envelope(int $seq, string $keypair, string $kid): array
    {
        $now = new DateTimeImmutable();
        $payload = (string) json_encode([
            'seq' => $seq,
            'installation_id' => self::INSTALLATION,
            'expires_at' => $now->modify('+7 days')->format(DATE_ATOM),
            'grace_until' => $now->modify('+21 days')->format(DATE_ATOM),
            'modules' => [['slug' => 'example', 'kind' => 'module', 'status' => 'active']],
            'ai' => [
                'used_pct' => 42.5,
                'state' => 'warn',
                'warn_pct' => 80,
                'resets_at' => $now->modify('+20 days')->format(DATE_ATOM),
                'frozen' => false,
                'topup_url' => 'https://cabinet.test/topup',
                'plan_url' => 'https://cabinet.test/plan',
            ],
        ]);

        return [
            'kid' => $kid,
            'payload' => base64_encode($payload),
            'sig' => base64_encode(sodium_crypto_sign_detached($payload, sodium_crypto_sign_secretkey($keypair))),
        ];
    }

    private function json(array $body): Response
    {
        $now = new DateTimeImmutable();

        return new Response(
            200,
            [],
            (string) json_encode(
                $body
                + [
                    'server_time' => $now->format(DATE_ATOM),
                    'next_sync_after' => $now->modify('+1 hour')->format(DATE_ATOM),
                ],
            ),
        );
    }

    private function ping(string $secret): \Symfony\Component\HttpFoundation\Response
    {
        $body = '{}';
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = implode("\n", [
            's2c',
            'POST',
            PingController::PATH,
            $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);

        $request = FluteRequest::create(PingController::PATH, 'POST', [], [], [], [], $body);
        $request->headers->add([
            'X-Flute-Key-Id' => 'fck_one',
            'X-Flute-Timestamp' => $timestamp,
            'X-Flute-Nonce' => $nonce,
            'X-Flute-Signature' => hash_hmac('sha256', $canonical, (string) hex2bin($secret)),
        ]);

        return ( new PingController() )->ping($request, app(CloudCallbackValidator::class), app(QueueService::class));
    }

    private function refusedSync(PlatformSyncService $sync): string
    {
        try {
            $sync->sync(force: true);
        } catch (PlatformAuthException $e) {
            return $e->envelopeCode();
        }

        self::fail('The platform refused, the sync must throw.');
    }
}
