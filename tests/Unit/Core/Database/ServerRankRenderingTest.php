<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities {
    if (!function_exists(__NAMESPACE__ . '\\asset')) {
        function asset($path): string
        {
            return '/assets/' . ltrim((string) $path, '/');
        }
    }
}

namespace Flute\Tests\Unit\Core\Database {
    use Flute\Core\Database\Entities\Server;
    use Flute\Tests\Support\FluteTestCase;

    final class ServerRankRenderingTest extends FluteTestCase
    {
        public function test_new_server_can_check_missing_db_connection_without_uninitialized_relation_error(): void
        {
            $server = new Server();

            self::assertNull($server->getDbConnection('custom'));
        }

        public function test_rank_image_rendering_escapes_rank_value_and_sanitizes_path_parts(): void
        {
            $server = new Server();
            $server->ranks = '../evil pack';
            $server->ranks_format = 'webp" onerror="alert(1)';

            $html = $server->getRank('"><script>alert(1)</script>', 0);

            self::assertStringNotContainsString('../', $html);
            self::assertStringNotContainsString('<script>', $html);
            self::assertStringNotContainsString('onerror', $html);
            self::assertStringContainsString('evilpack', $html);
            self::assertStringContainsString('scriptalert1script.webp', $html);
            self::assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        }

        public function test_rank_image_rendering_uses_safe_defaults_when_rank_pack_and_format_are_empty(): void
        {
            $server = new Server();
            $server->ranks = '***';
            $server->ranks_format = '...';

            $html = $server->getRank('5', 0);

            self::assertStringContainsString('/assets/assets/img/ranks/default/5.webp', $html);
            self::assertStringContainsString('alt="5"', $html);
        }
    }
}
