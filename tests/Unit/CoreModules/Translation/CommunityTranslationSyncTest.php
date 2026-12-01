<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Localization\CommunityTranslations;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use RuntimeException;

final class CommunityTranslationSyncTest extends FluteTestCase
{
    private const BASE = 'https://example.test';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-sync-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
        parent::tearDown();
    }

    public function test_a_string_whose_hash_matches_is_applied(): void
    {
        $hash = substr(hash('sha256', 'Hello'), 0, 16);
        $client = $this->client([new Response(200, [], json_encode([
            'format' => 2,
            'strings' => ['def' => ['hello' => [['h' => $hash, 't' => 'Привет']]]],
        ]))]);

        $result = $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello']]);

        self::assertTrue($result['ok']);
        self::assertSame(['def.hello' => 'Привет'], $this->store()->forLocale('ru'));
    }

    public function test_a_hash_mismatch_is_skipped(): void
    {
        $client = $this->client([new Response(200, [], json_encode([
            'format' => 2,
            'strings' => ['def' => ['hello' => [['h' => 'deadbeefdeadbeef', 't' => 'Привет']]]],
        ]))]);

        $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello']]);

        self::assertSame([], $this->store()->forLocale('ru'));
    }

    public function test_a_translation_that_drops_a_placeholder_is_skipped(): void
    {
        $hash = substr(hash('sha256', 'Hello, :name'), 0, 16);
        $client = $this->client([new Response(200, [], json_encode([
            'format' => 2,
            'strings' => ['def' => ['hello' => [['h' => $hash, 't' => 'Привет']]]],
        ]))]);

        $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello, :name']]);

        self::assertSame([], $this->store()->forLocale('ru'));
    }

    public function test_a_network_failure_keeps_the_previous_file(): void
    {
        $store = new CommunityTranslations($this->dir);
        $store->write(['ru' => ['def.hello' => 'Старый перевод']]);

        $client = new Client(['handler' => HandlerStack::create(new MockHandler([new RuntimeException('down')]))]);
        $result = $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello']]);

        self::assertFalse($result['ok']);
        self::assertSame(['def.hello' => 'Старый перевод'], ( new CommunityTranslations($this->dir) )->forLocale('ru'));
    }

    public function test_an_oversized_response_is_ignored(): void
    {
        $store = new CommunityTranslations($this->dir);
        $store->write(['ru' => ['def.hello' => 'Старый перевод']]);

        $client = $this->client([new Response(
            200,
            ['Content-Length' => (string) ( CommunityTranslationSync::MAX_BYTES + 1 )],
            '{}',
        )]);
        $result = $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello']]);

        self::assertFalse($result['ok']);
        self::assertSame(['def.hello' => 'Старый перевод'], ( new CommunityTranslations($this->dir) )->forLocale('ru'));
    }

    public function test_a_404_or_304_leaves_the_file_empty_on_first_sync(): void
    {
        $client = $this->client([new Response(404, [], '')]);

        $this->sync($client)->sync(['flute-core'], ['ru'], ['flute-core' => ['def.hello' => 'Hello']]);

        self::assertSame([], $this->store()->forLocale('ru'));
    }

    public function test_english_by_product_classifies_core_and_module_files(): void
    {
        $core = $this->dir . '/en-def.php';
        $module = $this->dir . '/app/Modules/Example/Resources/lang/en/login.php';
        mkdir(dirname($module), 0o777, true);
        file_put_contents($core, '<?php return ["save" => "Save"];');
        file_put_contents($module, '<?php return ["title" => "Log in"];');

        $files = [
            ['path' => $core, 'locale' => 'en', 'domain' => 'def'],
            ['path' => $module, 'locale' => 'en', 'domain' => 'login'],
        ];

        self::assertSame(
            [
                'flute-core' => ['def.save' => 'Save'],
                'example' => ['login.title' => 'Log in'],
            ],
            CommunityTranslationSync::englishByProduct($files),
        );
    }

    /** @param list<mixed> $queue */
    private function client(array $queue): Client
    {
        return new Client(['handler' => HandlerStack::create(new MockHandler($queue))]);
    }

    private function sync(Client $client): CommunityTranslationSync
    {
        return new CommunityTranslationSync($client, new CommunityTranslations($this->dir), self::BASE);
    }

    private function store(): CommunityTranslations
    {
        return new CommunityTranslations($this->dir);
    }

    private function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $this->remove($path . '/' . $entry);
            }
            @rmdir($path);
        } elseif (is_file($path)) {
            @unlink($path);
        }
    }
}
