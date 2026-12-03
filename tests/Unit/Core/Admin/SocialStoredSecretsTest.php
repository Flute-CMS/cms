<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Tests\Support\FluteTestCase;

final class SocialStoredSecretsTest extends FluteTestCase
{
    public function test_an_empty_secret_field_keeps_the_stored_secret(): void
    {
        $catalog = new SocialDriverCatalog();
        $settings = $catalog->extractSettingsFromRequest($catalog->keepStoredSecrets([
            'settings__id' => 'new-id',
            'settings__secret' => '',
            'settings__service_token' => '  ',
        ], ['id' => 'old-id', 'secret' => 's3cret', 'service_token' => 'tok', 'token' => 'bot']));

        self::assertSame(['id' => 'new-id', 'secret' => 's3cret', 'token' => 'bot'], $settings['keys']);
        self::assertSame('tok', $settings['service_token']);
    }

    public function test_a_typed_secret_replaces_the_stored_one(): void
    {
        $input = ( new SocialDriverCatalog() )->keepStoredSecrets(['settings__secret' => 'fresh'], ['secret' => 'old']);

        self::assertSame('fresh', $input['settings__secret']);
    }
}
