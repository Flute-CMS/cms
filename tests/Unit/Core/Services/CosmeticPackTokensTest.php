<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Services\CosmeticPackTokens;
    use Flute\Core\Services\EncryptService;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use RuntimeException;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class CosmeticPackTokensTest extends FluteTestCase
    {
        private const REPO = 'https://github.com/owner/private-pack';

        private string $file;

        protected function setUp(): void
        {
            parent::setUp();
            require_once \BASE_PATH . 'tests/Support/isolated_app.php';
            require_once \BASE_PATH . 'app/Helpers/Encrypt.php';

            $GLOBALS['__isolated_services'] = [EncryptService::class => new EncryptService(random_bytes(32))];
            $this->file = sys_get_temp_dir() . '/flute-pack-tokens-' . bin2hex(random_bytes(4)) . '.json';
        }

        protected function tearDown(): void
        {
            @unlink($this->file);
            parent::tearDown();
        }

        public function test_a_token_is_handed_out_only_for_the_repository_it_was_entered_for(): void
        {
            $tokens = new CosmeticPackTokens($this->file);
            $tokens->set('frames', 'SECRET', self::REPO);

            self::assertSame('SECRET', $tokens->get('frames', self::REPO));
            self::assertTrue($tokens->has('frames', self::REPO));
            self::assertNull($tokens->get('frames', 'https://example.org/owner/private-pack'));
            self::assertFalse($tokens->has('frames', 'https://example.org/owner/private-pack'));
            self::assertNull($tokens->get('frames', ''));
            self::assertStringNotContainsString('SECRET', (string) file_get_contents($this->file));
        }

        public function test_an_entry_stored_without_a_repository_is_never_handed_out(): void
        {
            $cipher = $GLOBALS['__isolated_services'][EncryptService::class]->encryptString('SECRET');
            file_put_contents($this->file, json_encode(['frames' => $cipher]));

            $tokens = new CosmeticPackTokens($this->file);

            self::assertNull($tokens->get('frames', self::REPO));
            self::assertFalse($tokens->has('frames', self::REPO));
        }

        public function test_a_token_needs_a_repository_and_an_empty_one_removes_it(): void
        {
            $tokens = new CosmeticPackTokens($this->file);
            $tokens->set('frames', 'SECRET', self::REPO);
            $tokens->set('frames', null);

            self::assertFalse($tokens->has('frames', self::REPO));

            $this->expectException(RuntimeException::class);
            $tokens->set('frames', 'SECRET');
        }
    }
}
