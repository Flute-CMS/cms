<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Tests\Support\FluteTestCase;

/**
 * Module-registered sections persist without core changes: the persister derives config writes from each definition's key and control.
 */
final class SettingsPersisterTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
    }

    public function test_required_text_is_flagged_when_empty_but_switches_never_are(): void
    {
        $persister = new SettingsPersister();
        $definitions = [
            SettingDefinition::make('mymod.token')->section('mymod')->required()->label('l.token'),
            SettingDefinition::make('mymod.enabled')->section('mymod')->control('switch')->required(),
        ];

        self::assertSame(['l.token'], $persister->requiredMissing($definitions, []));
        self::assertSame([], $persister->requiredMissing($definitions, ['token' => 'abc']));
    }

    public function test_switch_resolves_to_boolean_from_posted(): void
    {
        $persister = new SettingsPersister();
        $switch = SettingDefinition::make('mymod.enabled')->section('mymod')->control('switch');

        self::assertTrue($persister->resolveValue($switch, ['enabled' => '1']));
        self::assertFalse($persister->resolveValue($switch, ['enabled' => '0']));

        // Absent (hidden by a when/within group) keeps the stored config value.
    }

    /**
     * Sudo is per field: only a sensitive key whose value actually changes asks
     * for elevation — the site name never does, an untouched secret never does.
     */
    public function test_sensitive_changes_flags_only_changed_sensitive_keys(): void
    {
        $persister = new SettingsPersister();
        $stored = [
            'app.name' => 'Site',
            'mail.password' => 'old-secret',
            'mail.port' => 587,
            'auth.check_ip' => false,
            'auth.only_social' => false,
            'app.debug_ips' => ['1.1.1.1', '2.2.2.2'],
            'auth.two_factor.issuer' => 'Flute',
        ];
        $current = static fn(string $key): mixed => $stored[$key] ?? null;
        $definitions = [
            SettingDefinition::make('app.name'),
            SettingDefinition::make('mail.password')->control('password')->sensitive(),
            SettingDefinition::make('mail.port')->control('number')->sensitive(),
            SettingDefinition::make('auth.check_ip')->control('switch')->sensitive(),
            SettingDefinition::make('auth.only_social')->control('buttongroup')->sensitive(),
            SettingDefinition::make('app.debug_ips')->sensitive(),
            SettingDefinition::make('auth.two_factor.issuer')->input('two_factor_issuer')->sensitive(),
        ];
        $untouched = [
            'name' => 'Renamed site',
            // drawn empty: the secret never goes into the page
            'password' => '',
            'port' => '587',
            'check_ip' => '0',
            'only_social' => '0',
            'debug_ips' => '2.2.2.2, 1.1.1.1',
            // two_factor_issuer absent: hidden by a when-group, keeps its value
        ];
        $keys = static fn(array $defs): array => array_map(static fn(SettingDefinition $d): string => $d->key, $defs);

        self::assertSame([], $persister->sensitiveChanges($definitions, $untouched, $current));
        self::assertSame(
            ['mail.password', 'auth.check_ip', 'app.debug_ips'],
            $keys($persister->sensitiveChanges(
                $definitions,
                ['password' => 'new', 'check_ip' => '1', 'debug_ips' => '1.1.1.1'] + $untouched,
                $current,
            )),
        );
    }

    public function test_an_empty_secret_keeps_the_stored_one_and_counts_as_present(): void
    {
        $persister = new SettingsPersister();
        $secret = SettingDefinition::make('mail.password')->control('password')->required()->label('l.password');
        $GLOBALS['__settings_persister_config'] = ['mail.password' => 'old-secret'];

        try {
            self::assertSame('old-secret', $persister->resolveValue($secret, ['password' => '']));
            self::assertSame('new', $persister->resolveValue($secret, ['password' => 'new']));
            self::assertSame([], $persister->requiredMissing([$secret], ['password' => '']));

            $GLOBALS['__settings_persister_config'] = [];
            self::assertSame(['l.password'], $persister->requiredMissing([$secret], ['password' => '']));
        } finally {
            unset($GLOBALS['__settings_persister_config']);
        }
    }

    public function test_scalar_and_multiselect_controls_resolve_expected_shapes(): void
    {
        $persister = new SettingsPersister();

        $text = SettingDefinition::make('mymod.name')->section('mymod');
        self::assertSame('Hello', $persister->resolveValue($text, ['name' => 'Hello']));
        self::assertSame('first', $persister->resolveValue($text, ['name' => ['first', 'second']]));

        $multi = SettingDefinition::make('mymod.roles')->section('mymod')->control('multiselect');
        self::assertSame(['a', 'b'], $persister->resolveValue($multi, ['roles' => ['a', '', 'b', null]]));
        self::assertSame([], $persister->resolveValue($multi, ['roles' => '']));
        self::assertSame(['solo'], $persister->resolveValue($multi, ['roles' => 'solo']));
        // Nested junk + empty-selection sentinel (field present, no values).
        self::assertSame([], $persister->resolveValue($multi, ['roles' => [['']]]));
        self::assertSame(['7', '8'], $persister->resolveValue($multi, ['roles' => [['7'], '8', '']]));
        self::assertSame([], $persister->resolveValue($multi, ['roles__present' => '1']));
    }

    public function test_single_choice_outside_its_options_keeps_the_stored_value(): void
    {
        $GLOBALS['__settings_persister_config'] = ['filesystems.default' => 'local', 'auth.only_social' => '0'];
        $persister = new SettingsPersister();
        $disk = SettingDefinition::make('filesystems.default')
            ->input('public_disk')
            ->control('select')
            ->options(['local' => 'Local', 's3' => 'S3']);
        $mode = SettingDefinition::make('auth.only_social')
            ->control('buttongroup')
            ->options(['0' => 'No', '1' => 'Yes']);
        $picker = SettingDefinition::make('mymod.role')->control('select')->options([])->props(['source' => 'roles']);

        self::assertSame('s3', $persister->resolveValue($disk, ['public_disk' => 's3']));
        self::assertSame('local', $persister->resolveValue($disk, ['public_disk' => 'ftp']));
        self::assertSame('', $persister->resolveValue($disk, ['public_disk' => '']));
        self::assertSame(1, $persister->resolveValue($mode, ['only_social' => 1]));
        self::assertSame('0', $persister->resolveValue($mode, ['only_social' => '2']));
        self::assertSame('7', $persister->resolveValue($picker, ['role' => '7']));

        $closed = SettingDefinition::make('filesystems.default')
            ->input('public_disk')
            ->control('select')
            ->options(['local' => 'Local', 's3' => 'S3'])
            ->props(['allowEmpty' => false]);
        self::assertSame('local', $persister->resolveValue($closed, ['public_disk' => '']));
        self::assertSame('local', $persister->resolveValue($closed, ['public_disk' => ['x' => 's3']]));
        unset($GLOBALS['__settings_persister_config']);
    }

    public function test_closed_multi_choice_keeps_only_drawn_options(): void
    {
        $persister = new SettingsPersister();
        $closed = SettingDefinition::make('mymod.modes')->control('multiselect')->options(['a' => 'A', 'b' => 'B']);
        $chips = SettingDefinition::make('mymod.looks')->control('chips')->options(['like' => 'Like']);
        $emoji = SettingDefinition::make('mymod.reactions')
            ->control('chips')
            ->options(['like' => 'Like'])
            ->props(['emoji' => 'p']);
        $picker = SettingDefinition::make('mymod.roles')
            ->control('multiselect')
            ->options(['1' => 'One'])
            ->props(['source' => 'roles']);

        self::assertSame(['a'], $persister->resolveValue($closed, ['modes' => ['a', 'zzz']]));
        self::assertSame([], $persister->resolveValue($chips, ['looks' => ['evil']]));
        self::assertSame(['like', '🔥'], $persister->resolveValue($emoji, ['reactions' => ['like', '🔥']]));
        self::assertSame(['1', '9'], $persister->resolveValue($picker, ['roles' => ['1', '9']]));
    }

    public function test_a_ticked_clear_box_removes_the_stored_secret_and_asks_for_sudo(): void
    {
        $GLOBALS['__settings_persister_config'] = ['mail.password' => 'old-secret'];
        $persister = new SettingsPersister();
        $secret = SettingDefinition::make('mail.password')->control('password')->sensitive()->label('l.password');
        $current = static fn(): string => 'old-secret';

        try {
            self::assertSame('old-secret', $persister->resolveValue($secret, [
                'password' => '',
                'password__clear' => '0',
            ]));
            self::assertSame('', $persister->resolveValue($secret, ['password' => '', 'password__clear' => '1']));
            self::assertSame('new', $persister->resolveValue($secret, ['password' => 'new', 'password__clear' => '1']));
            self::assertSame([], $persister->sensitiveChanges([$secret], ['password' => ''], $current));
            self::assertSame(
                [$secret],
                $persister->sensitiveChanges([$secret], ['password' => '', 'password__clear' => '1'], $current),
            );
            self::assertSame(
                ['l.password'],
                $persister->requiredMissing([$secret->required()], ['password' => '', 'password__clear' => '1']),
            );
        } finally {
            unset($GLOBALS['__settings_persister_config']);
        }
    }
}

namespace Flute\Admin\UI\Settings;

if (!function_exists(__NAMESPACE__ . '\config')) {
    /** Stored values for the persister's keep-what-is-stored paths; the unit suite boots no container. */
    function config(?string $key = null, mixed $default = null): mixed
    {
        return $GLOBALS['__settings_persister_config'][$key] ?? $default;
    }
}
