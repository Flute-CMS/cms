<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Services\AdminServersService;
use Flute\Admin\Packages\Server\Services\RankPackUploader;
use Flute\Tests\Support\FluteTestCase;

final class AdminServersRankPackSafetyTest extends FluteTestCase
{
    public function test_rank_pack_name_sanitizer_rejects_pure_traversal_names(): void
    {
        $service = new AdminServersService();

        self::assertNull($this->sanitize($service, '..'));
        self::assertNull($this->sanitize($service, '../'));
        self::assertNull($this->sanitize($service, './'));
    }

    public function test_rank_pack_name_sanitizer_keeps_safe_name_shape(): void
    {
        $service = new AdminServersService();

        self::assertSame('cs2-premier', $this->sanitize($service, 'cs2-premier'));
        self::assertSame('bad_script', $this->sanitize($service, 'bad<script>'));
        self::assertSame('nested_pack', $this->sanitize($service, 'nested/pack'));
    }

    private function sanitize(AdminServersService $service, ?string $name): ?string
    {
        return RankPackUploader::sanitizeName($name);
    }
}
