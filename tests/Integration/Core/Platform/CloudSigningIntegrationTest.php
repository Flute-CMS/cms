<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform {
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\Entities\CloudCredential;
    use Flute\Core\Platform\Cloud\CloudCallbackValidator;
    use Flute\Core\Platform\Storage\CloudCredentialStore;
    use Flute\Tests\Support\IntegrationTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

    /**
     * Cloud callback signatures: a valid s2c callback passes; a tampered, expired, replayed or unknown-tenant one is refused.
     * The s2c canonical string is built by hand, mirroring CloudCallbackValidator::validate().
     */
    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class CloudSigningIntegrationTest extends IntegrationTestCase
    {
        private const KEY_ID = 'phpunit-tenant';

        public function test_valid_callback_signature_is_accepted(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $hmacSecret = $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $body = json_encode(['ok' => true]);
            $signature = $this->sign($hmacSecret, '/platform/callback', $timestamp, $nonce, $body);

            $validator = app(CloudCallbackValidator::class);

            self::assertTrue($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
        }

        public function test_tampered_body_is_rejected(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $hmacSecret = $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $signature = $this->sign($hmacSecret, '/platform/callback', $timestamp, $nonce, '{"ok":true}');

            $validator = app(CloudCallbackValidator::class);

            self::assertFalse($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                '{"ok":false}',
            ));
        }

        public function test_tampered_signature_is_rejected(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $hmacSecret = $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $body = '{"ok":true}';
            $signature = $this->sign($hmacSecret, '/platform/callback', $timestamp, $nonce, $body);
            $flipped = substr_replace($signature, $signature[0] === 'a' ? 'b' : 'a', 0, 1);

            $validator = app(CloudCallbackValidator::class);

            self::assertFalse($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $flipped,
                '/platform/callback',
                $body,
            ));
        }

        public function test_expired_timestamp_is_rejected(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $hmacSecret = $this->seedCredential();

            // 10 minutes old — outside the 300s skew window.
            $timestamp = (string) ( time() - 600 );
            $nonce = bin2hex(random_bytes(16));
            $body = '{"ok":true}';
            $signature = $this->sign($hmacSecret, '/platform/callback', $timestamp, $nonce, $body);

            $validator = app(CloudCallbackValidator::class);

            self::assertFalse($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
        }

        public function test_replayed_nonce_is_rejected_on_second_use(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $hmacSecret = $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $body = '{"ok":true}';
            $signature = $this->sign($hmacSecret, '/platform/callback', $timestamp, $nonce, $body);

            $validator = app(CloudCallbackValidator::class);

            self::assertTrue($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
            self::assertFalse($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
        }

        public function test_unknown_tenant_key_is_rejected(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $body = '{"ok":true}';
            // Signed with SOME secret but presented under a tenant header that
            // has no stored credential at all.
            $signature = $this->sign(bin2hex(random_bytes(32)), '/platform/callback', $timestamp, $nonce, $body);

            $validator = app(CloudCallbackValidator::class);

            self::assertFalse($validator->validate(
                'unknown-tenant',
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
        }

        public function test_signature_from_wrong_secret_is_rejected(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            $this->seedCredential();

            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $body = '{"ok":true}';
            // Correct tenant header, but the signature was produced with a
            // different (attacker-controlled) secret.
            $signature = $this->sign(bin2hex(random_bytes(32)), '/platform/callback', $timestamp, $nonce, $body);

            $validator = app(CloudCallbackValidator::class);

            self::assertFalse($validator->validate(
                self::KEY_ID,
                $timestamp,
                $nonce,
                $signature,
                '/platform/callback',
                $body,
            ));
        }

        public function test_malformed_stored_secret_is_rejected_not_fatal(): void
        {
            $app = $this->bootApp('/', 'GET');
            $app->get(DatabaseConnection::class)->getOrm();

            foreach (CloudCredential::findAll() as $row) {
                $row->delete();
            }
            app(CloudCredentialStore::class)->save(self::KEY_ID, 'full_' . bin2hex(random_bytes(16)), 'not-hex');

            self::assertFalse(app(CloudCallbackValidator::class)->validate(
                self::KEY_ID,
                (string) time(),
                bin2hex(random_bytes(16)),
                str_repeat('0', 64),
                '/platform/callback',
                '{"ok":true}',
            ));
        }

        /** Seeds a single active credential and returns its plaintext HMAC secret. */
        private function seedCredential(): string
        {
            foreach (CloudCredential::findAll() as $row) {
                $row->delete();
            }

            $hmacSecret = bin2hex(random_bytes(32));

            app(CloudCredentialStore::class)->save(self::KEY_ID, 'full_' . bin2hex(random_bytes(16)), $hmacSecret);

            return $hmacSecret;
        }

        private function sign(string $hmacSecret, string $path, string $timestamp, string $nonce, string $body): string
        {
            $canonical =
                "s2c\n"
                . "POST\n"
                . $path
                . "\n"
                . $timestamp
                . "\n"
                . $nonce
                . "\n"
                . strtolower(bin2hex(hash('sha256', $body, true)));

            return strtolower(bin2hex(hash_hmac('sha256', $canonical, hex2bin($hmacSecret), true)));
        }

        protected function tearDown(): void
        {
            try {
                foreach (CloudCredential::findAll() as $row) {
                    $row->delete();
                }
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — cleanup of rows the test may have removed.
            }

            parent::tearDown();
        }
    }
}
