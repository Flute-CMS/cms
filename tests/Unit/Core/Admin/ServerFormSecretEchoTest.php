<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
    use Flute\Admin\UI\Form\Field;
    use Flute\Tests\Support\FluteTestCase;

    final class ServerFormSecretEchoTest extends FluteTestCase
    {
        public function test_wizard_draft_rcon_password_is_not_rendered_back(): void
        {
            $rcon = ServerFormBuilder::connectionFields(null, ['ip' => '203.0.113.10', 'rcon' => 'hunter2'])[1];

            self::assertInstanceOf(Field::class, $rcon);
            self::assertSame('rcon', $rcon->name());
            self::assertNull($rcon->getProp('value'));
            self::assertSame('admin-server.add.rcon_keep', $rcon->getProp('placeholder'));
        }

        public function test_empty_draft_shows_the_plain_placeholder(): void
        {
            $rcon = ServerFormBuilder::connectionFields(null, [])[1];

            self::assertSame('admin-server.fields.rcon.placeholder', $rcon->getProp('placeholder'));
        }
    }
}
