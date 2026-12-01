<?php

declare(strict_types = 1);

/*
 * Helpers are stubbed per namespace: no container.
 */

namespace Flute\Admin\Packages\Server\Support {
    if (!function_exists(__NAMESPACE__ . '\__')) {
        function __(string $key, array $vars = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Packages\Server\Support\GameMenuAdmin;
    use Flute\Admin\UI\PageContext;
    use Flute\Tests\Support\FluteTestCase;

    final class GameMenuAdminResetTest extends FluteTestCase
    {
        public function test_malformed_item_id_is_refused_instead_of_resetting_the_whole_scope(): void
        {
            $result = ( new GameMenuAdmin() )->reset(PageContext::permissive(['id' => 'not a valid id!']));

            self::assertStringContainsString('admin-server.menu.messages.invalid', json_encode($result->operations()));
        }
    }
}
