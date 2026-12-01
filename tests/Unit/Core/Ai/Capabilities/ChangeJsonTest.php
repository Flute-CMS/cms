<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities;

use Flute\Core\Ai\Capabilities\Change;
use Flute\Tests\Support\FluteTestCase;

final class ChangeJsonTest extends FluteTestCase
{
    public function test_an_encoded_config_file_change_carries_neither_its_contents_nor_its_path(): void
    {
        $change = Change::file(
            '/srv/site/config/app.php',
            "<?php return ['key' => 'old'];",
            "<?php return ['key' => 'secret'];",
            'app.key',
        );

        $json = (string) json_encode([$change]);

        self::assertStringNotContainsString('secret', $json);
        self::assertStringNotContainsString('/srv/site', $json);
        self::assertSame([['entity' => Change::FILE, 'id' => null, 'label' => 'app.key']], json_decode($json, true));
    }

    public function test_an_encoded_row_change_keeps_its_id_and_label(): void
    {
        $change = Change::updated('App\\Entity', 7, ['name' => 'a'], ['name' => 'b'], 'renamed');

        self::assertSame(
            ['entity' => 'App\\Entity', 'id' => 7, 'label' => 'renamed'],
            json_decode((string) json_encode($change), true),
        );
    }
}
