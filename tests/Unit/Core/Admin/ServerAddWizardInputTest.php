<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\UI\Form\Fields\KeyValue;
use Flute\Tests\Support\FluteTestCase;

final class ServerAddWizardInputTest extends FluteTestCase
{
    public function test_address_field_accepts_what_owners_paste(): void
    {
        self::assertSame(
            ['play.example.com', '25577'],
            ServerAddDraft::parseAddress(' play.example.com:25577 ', 25565),
        );
        self::assertSame(['1.2.3.4', '27015'], ServerAddDraft::parseAddress('1.2.3.4', 27015), 'no port → default');
        self::assertSame(['1.2.3.4', '27016'], ServerAddDraft::parseAddress('connect 1.2.3.4:27016', 27015));
        self::assertSame(['1.2.3.4', '27016'], ServerAddDraft::parseAddress('steam://connect/1.2.3.4:27016/pw', 27015));
        self::assertSame(['1.2.3.4', '27016'], ServerAddDraft::parseAddress('1.2.3.4 27016', 27015));
        self::assertSame(['1.2.3.4', '27016'], ServerAddDraft::parseAddress('connect 1.2.3.4:27016;', 27015));
        self::assertSame(
            ['host:abc', '27015'],
            ServerAddDraft::parseAddress('host:abc', 27015),
            'non-numeric tail is left to validation',
        );
    }

    public function test_plugin_catalog_is_only_what_modules_register(): void
    {
        self::assertSame([], IntegrationCatalog::catalog([]), 'core ships no plugin catalogue');

        $catalog = IntegrationCatalog::catalog([
            'sourcebans' => ['label' => 'SourceBans++', 'shared' => true], // registered for the overview only
            'Zeta' => ['label' => 'Zeta', 'games' => ['730']],
            'LR' => [
                'label' => 'Levels Ranks',
                'games' => ['730', 240],
                'popular' => true,
                'logo' => ' https://x/lr.png ',
                'sections' => ['Levels_Ranks'],
                'count' => ['table' => 'lvl_base', 'label' => '%count% players'],
            ],
        ]);

        self::assertSame(['LR', 'Zeta'], array_keys($catalog), 'no games → not offered; popular first');
        self::assertSame(['730', '240'], $catalog['LR']['games']);
        self::assertSame('https://x/lr.png', $catalog['LR']['logo']);
        self::assertSame(['levels_ranks'], $catalog['LR']['sections']);
        self::assertSame('lvl_base', $catalog['LR']['count']['table']);
        self::assertNull($catalog['Zeta']['logo'], 'no logo → no image, the name leads');
    }

    public function test_default_ports(): void
    {
        self::assertSame(25565, ServerAddDraft::defaultPort('minecraft'));
        self::assertSame(27015, ServerAddDraft::defaultPort('730'));
    }

    public function test_key_value_rows_parse_to_typed_map(): void
    {
        self::assertSame(
            ['group' => 'vip', 'days' => 30, 'ratio' => 1.5, 'silent' => false, 'note' => '007x'],
            KeyValue::parse([
                ['key' => ' group ', 'value' => 'vip'],
                ['key' => 'days', 'value' => '30'],
                ['key' => 'ratio', 'value' => '1.5'],
                ['key' => 'silent', 'value' => 'false'],
                ['key' => 'note', 'value' => '007x'],
                ['key' => '', 'value' => 'dropped'],
                'garbage',
            ]),
        );
        self::assertSame([], KeyValue::parse('not rows'));
    }
}
