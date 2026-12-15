<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Packages\MainSettings\Services\Settings\LocalizationSection;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Tests\Support\FluteTestCase;

final class MainSettingsInputNormalizationTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_an_ip_list_is_trimmed_and_keeps_each_address_once(): void
    {
        $ips = SettingDefinition::make('app.debug_ips')
            ->control('multiselect')
            ->props(['source' => '', 'custom' => true]);

        self::assertSame(
            ['127.0.0.1', '10.0.0.1'],
            ( new SettingsPersister() )->resolveValue($ips, [
                'debug_ips' => [' 127.0.0.1 ', '', ['10.0.0.1'], '127.0.0.1'],
            ]),
        );
    }

    public function test_only_languages_the_site_ships_are_switched_on(): void
    {
        self::assertSame(
            ['ru', 'en'],
            LocalizationSection::switchedOnLocales([
                'ru' => '1',
                'de' => '0',
                'en' => 'on',
                '../../storage' => '1',
                'xx' => '1',
            ], ['en', 'ru', 'de']),
        );
        self::assertSame([], LocalizationSection::switchedOnLocales('en', ['en']));
    }

    public function test_a_choice_with_a_boolean_default_stores_a_boolean(): void
    {
        $mode = SettingDefinition::make('auth.only_social')
            ->control('buttongroup')
            ->options(['0' => 'standard', '1' => 'social'])
            ->default(false);

        self::assertTrue(( new SettingsPersister() )->resolveValue($mode, ['only_social' => '1']));
        self::assertFalse(( new SettingsPersister() )->resolveValue($mode, ['only_social' => '0']));
    }

    public function test_a_required_field_hidden_by_its_condition_is_not_asked_for(): void
    {
        $host = SettingDefinition::make('mail.host')->when('smtp')->required()->label('l.host');

        self::assertSame([], ( new SettingsPersister() )->requiredMissing([$host], ['smtp' => '0']));
        self::assertSame(
            ['l.host'],
            ( new SettingsPersister() )->requiredMissing([$host], ['smtp' => '1', 'host' => '']),
        );
    }

    public function test_url_and_email_inputs_must_hold_one(): void
    {
        $url = SettingDefinition::make('app.url')->control('url');
        $from = SettingDefinition::make('mail.from')->control('email');
        $check = static fn(array $posted): array => array_keys(SaveSectionAction::refusedFormats(
            [$url, $from],
            $posted,
        ));

        self::assertSame(['url', 'from'], $check(['url' => 'javascript:alert(1)', 'from' => 'nobody']));
        self::assertSame([], $check(['url' => 'https://example.com', 'from' => 'noreply@example.com']));
        self::assertSame([], $check(['url' => '', 'from' => '']));
    }

    public function test_a_single_value_posted_as_a_list_is_refused_before_it_is_checked(): void
    {
        $port = SettingDefinition::make('mail.port')
            ->control('number')
            ->props(['min' => 1, 'max' => 65535, 'step' => 1]);
        $url = SettingDefinition::make('app.url')->control('url');
        $ips = SettingDefinition::make('app.debug_ips')->control('multiselect');
        $refused = static fn(array $posted): array => array_keys(
            SaveSectionAction::typedNumbers([$port, $url, $ips], $posted)[1],
        );

        self::assertSame(['port', 'url'], $refused(['port' => ['-1'], 'url' => ['not-a-url']]));
        self::assertSame(['debug_ips'], $refused(['debug_ips' => '127.0.0.1']));
        self::assertSame(['port'], $refused(['port' => '25.5']));
        self::assertSame([], $refused(['port' => '587', 'url' => 'https://example.com', 'debug_ips' => ['127.0.0.1']]));
    }

    public function test_a_number_is_read_by_its_value_whether_it_came_as_json_or_as_text(): void
    {
        $port = SettingDefinition::make('mail.port')
            ->control('number')
            ->props(['min' => 1, 'max' => 65535, 'step' => 1]);
        $ratio = SettingDefinition::make('app.ratio')->control('number');
        $save = static fn(array $posted): array => SaveSectionAction::typedNumbers([$port, $ratio], $posted);

        foreach ([25.5, '25.5', true, false, null, INF, NAN, 'many'] as $refused) {
            self::assertSame(['port'], array_keys($save(['port' => $refused])[1]), var_export($refused, true));
        }
        foreach ([587, 587.0, '587', '0587', '587.0', ' 587 '] as $accepted) {
            self::assertSame([['port' => 587], []], $save(['port' => $accepted]), var_export($accepted, true));
        }
        self::assertSame(['port'], array_keys($save(['port' => -1])[1]));
        self::assertSame(['port'], array_keys($save(['port' => 1e9])[1]));
        self::assertSame([['ratio' => 2.5], []], $save(['ratio' => 2.5]));
        self::assertSame([['ratio' => 3], []], $save(['ratio' => '3']));

        $keyed = SettingDefinition::make('app.limits.daily')->input('limits[daily]')->control('number');
        self::assertSame([], SaveSectionAction::typedNumbers([$keyed], ['limits' => ['daily' => '5']])[1]);
    }

    public function test_language_switches_left_out_of_the_request_are_not_persisted(): void
    {
        $definitions = [
            SettingDefinition::make('lang.locale')->input('locale')->control('select'),
            SettingDefinition::make('lang.available')->input('available[en]')->control('switch'),
            SettingDefinition::make('lang.available')->input('available[ru]')->control('switch'),
        ];

        [$kept] = LocalizationSection::fold($definitions, ['locale' => 'en', 'timezone' => 'UTC']);

        self::assertSame(['lang.locale'], array_map(static fn(SettingDefinition $d): string => $d->key, $kept));
        self::assertSame([], SaveSectionAction::typedNumbers($definitions, ['available' => ['en' => '1']])[1]);
    }

    public function test_text_that_breaks_its_pattern_is_refused(): void
    {
        $definitions = [SettingDefinition::make('mymod.day')->props(['pattern' => '\\d\\d-\\d\\d|today'])];

        foreach (['12-15', ' today ', ''] as $ok) {
            self::assertSame([], SaveSectionAction::refusedFormats($definitions, ['day' => $ok]));
        }
        foreach (['1-15', 'today12-15', "12-15\n1"] as $bad) {
            self::assertArrayHasKey('day', SaveSectionAction::refusedFormats($definitions, ['day' => $bad]));
        }
    }
}
