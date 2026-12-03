<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Servers {
    use Flute\Core\Api\GameLink\LinkSignature;
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\Entities\Server;
    use Flute\Core\Servers\ServerConnectTokenService;
    use Flute\Tests\Support\IntegrationTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

    /**
     * Connect pull token: only its sha256 hash is stored, the plaintext comes back once on reset, and its key id is the only way back to a Server.
     */
    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class ServerConnectTokenServiceTest extends IntegrationTestCase
    {
        public function test_reset_returns_a_plaintext_token_that_resolves_back_to_the_server(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $server = $this->makeServer();

            try {
                $service = new ServerConnectTokenService();
                $plain = $service->reset($server);

                self::assertStringStartsWith('flute_srv_', $plain);
                self::assertNotNull($server->connect_token);
                // Only the hash is persisted — the plaintext must never be stored as-is.
                self::assertNotSame($plain, $server->connect_token);
                self::assertSame(hash('sha256', $plain), $server->connect_token);

                $resolved = $service->resolveKeyId(self::keyId($plain));

                self::assertNotNull($resolved);
                self::assertSame($server->id, $resolved->id);
            } finally {
                $this->deleteServer($server);
            }
        }

        public function test_resolve_rejects_a_token_that_was_never_issued(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $server = $this->makeServer();

            try {
                $service = new ServerConnectTokenService();
                $service->reset($server);

                self::assertNull($service->resolveKeyId(self::keyId('flute_srv_' . bin2hex(random_bytes(24)))));
            } finally {
                $this->deleteServer($server);
            }
        }

        public function test_a_malformed_key_id_names_no_server(): void
        {
            $service = new ServerConnectTokenService();

            self::assertNull($service->resolveKeyId('not-a-key-id'));
            self::assertNull($service->resolveKeyId(''));
        }

        public function test_reset_rotates_the_token_and_invalidates_the_previous_one(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $server = $this->makeServer();

            try {
                $service = new ServerConnectTokenService();
                $first = $service->reset($server);
                $second = $service->reset($server);

                self::assertNotSame($first, $second);
                self::assertNull($service->resolveKeyId(self::keyId($first)));
                self::assertNotNull($service->resolveKeyId(self::keyId($second)));
            } finally {
                $this->deleteServer($server);
            }
        }

        public function test_revoke_disables_pulling_and_resolve_stops_working(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $server = $this->makeServer();

            try {
                $service = new ServerConnectTokenService();
                $plain = $service->reset($server);

                self::assertTrue($service->hasToken($server));

                $service->revoke($server);

                self::assertFalse($service->hasToken($server));
                self::assertNull($service->resolveKeyId(self::keyId($plain)));
            } finally {
                $this->deleteServer($server);
            }
        }

        private function makeServer(): Server
        {
            $server = new Server();
            $server->name = 'PHPUnit Connect ' . bin2hex(random_bytes(4));
            $server->ip = '127.0.0.1';
            $server->port = 27015;
            $server->mod = 'cs2';
            $server->saveOrFail();

            return $server;
        }

        private function deleteServer(Server $server): void
        {
            try {
                $server->delete();
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — cleanup of a row the test may have removed.
            }
        }

        private static function keyId(string $token): string
        {
            return LinkSignature::keyId(LinkSignature::keyFromToken($token));
        }
    }
}
