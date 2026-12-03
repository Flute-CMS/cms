<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Packages\MainSettings\Services\CoreSettingsProvider;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsSaveTest extends IntegrationTestCase
{
    public function test_every_drawn_field_is_stored_under_its_own_config_key(): void
    {
        $this->bootApp();
        $registry = new SettingsRegistry();
        ( new CoreSettingsProvider() )->register($registry);
        $before = (bool) config('app.maintenance_show_timer');
        $title = 'Back at ' . bin2hex(random_bytes(3));

        $result = $this->save([
            '_section' => 'maintenance',
            'maintenance_title' => $title,
            'maintenance_show_timer' => $before ? '0' : '1',
        ]);

        self::assertTrue($result->isOk());
        self::assertSame($title, config('app.maintenance_title'));
        self::assertSame(!$before, config('app.maintenance_show_timer'));
    }

    public function test_language_switches_store_one_list_and_the_default_language_stays_on_it(): void
    {
        $this->bootApp();
        $all = array_values(array_map('strval', (array) config('lang.all', [])));
        self::assertContains('en', $all);
        self::assertContains('ru', $all);
        $switches = array_fill_keys($all, '0');

        $result = $this->save([
            '_section' => 'localization',
            'timezone' => (string) config('app.timezone', 'UTC'),
            'locale' => 'ru',
            'available' => ['en' => '1'] + $switches,
        ]);

        self::assertTrue($result->isOk(), (string) json_encode($result->operations()));
        self::assertSame(['en'], config('lang.available'));
        self::assertSame('en', config('lang.locale'), 'a language that is switched off cannot be the default');
    }

    public function test_mail_saves_with_smtp_off_although_its_hidden_fields_are_required(): void
    {
        $this->bootApp();
        config()->set('mail.smtp', true);
        config()->set('mail.host', '');

        $off = $this->save(['_section' => 'mailing', 'smtp' => '0']);
        self::assertTrue($off->isOk());
        self::assertFalse(config('mail.smtp'));

        $on = $this->save(['_section' => 'mailing', 'smtp' => '1', 'host' => '', 'from' => 'not-an-address']);
        self::assertFalse($on->isOk(), 'with SMTP on its address must be one');
    }

    public function test_a_changed_robots_value_moves_the_pages_that_carried_the_old_one(): void
    {
        $this->bootApp();
        $old = (string) config('app.robots');
        $next = $old === 'noindex, nofollow' ? 'index, follow' : 'noindex, nofollow';
        $carrying = \Flute\Core\Database\Entities\Page::findAll(['robots' => $old]);

        try {
            self::assertTrue($this->save(['_section' => 'seo', 'robots' => $next])->isOk());
            self::assertSame($next, config('app.robots'));
            foreach ($carrying as $page) {
                self::assertSame($next, \Flute\Core\Database\Entities\Page::findByPK($page->id)?->robots);
            }
        } finally {
            $this->save(['_section' => 'seo', 'robots' => $old]);
        }
    }

    public function test_a_platform_switch_is_saved(): void
    {
        $this->bootApp();
        $before = (bool) config('app.db_persistent', false);

        $result = $this->save(['_section' => 'platform', 'db_persistent' => $before ? '0' : '1']);

        self::assertTrue($result->isOk());
        self::assertSame(!$before, (bool) config('app.db_persistent'));
    }

    public function test_a_choice_outside_the_drawn_options_keeps_the_stored_value(): void
    {
        $this->bootApp();
        $duration = config('auth.remember_me_duration');
        $onlySocial = (bool) config('auth.only_social');
        $changeUri = (bool) config('profile.change_uri');
        $onlyModal = (bool) config('auth.only_modal');

        $security = $this->save([
            '_section' => 'security',
            'remember_me_duration' => '999999',
            'change_uri' => $changeUri ? '0' : '1',
        ]);
        $access = $this->save([
            '_section' => 'access',
            'only_social' => $onlySocial ? 'false' : 'true',
            'only_modal' => $onlyModal ? '0' : '1',
        ]);

        self::assertTrue($security->isOk());
        self::assertTrue($access->isOk());
        self::assertSame(!$changeUri, (bool) config('profile.change_uri'), 'the save went through');
        self::assertSame(!$onlyModal, (bool) config('auth.only_modal'), 'the save went through');
        self::assertSame($duration, config('auth.remember_me_duration'));
        self::assertSame($onlySocial, (bool) config('auth.only_social'));
    }

    public function test_the_ask_again_choice_is_stored_as_the_switch_and_the_moderation_time(): void
    {
        $this->bootApp();
        $times = ['_section' => 'security', 'elevation_ttl' => '1800', 'elevation_max' => '28800'];

        self::assertTrue($this->save($times + ['step_up' => 'all'])->isOk());
        self::assertTrue((bool) config('auth.step_up_enabled'));
        self::assertSame(0, config('auth.elevation_moderation_ttl'), 'moderation asked like a sensitive action');
        self::assertSame('1800', (string) config('auth.elevation_ttl'));
        self::assertSame('28800', (string) config('auth.elevation_max'));

        self::assertTrue(
            $this->save($times + ['step_up' => 'sensitive', 'elevation_moderation_ttl' => '86400'])->isOk(),
        );
        self::assertTrue((bool) config('auth.step_up_enabled'));
        self::assertSame('86400', (string) config('auth.elevation_moderation_ttl'));

        // The times are hidden with "never", so they are not posted and stay.
        self::assertTrue($this->save(['_section' => 'security', 'step_up' => 'never'])->isOk());
        self::assertFalse((bool) config('auth.step_up_enabled'));
        self::assertSame('86400', (string) config('auth.elevation_moderation_ttl'));
        self::assertSame('1800', (string) config('auth.elevation_ttl'));

        self::assertTrue($this->save(['_section' => 'security', 'step_up' => 'sometimes'])->isOk());
        self::assertFalse((bool) config('auth.step_up_enabled'), 'a word outside the choice changes nothing');
    }

    public function test_times_that_contradict_each_other_are_refused_beside_the_field(): void
    {
        $this->bootApp();
        $asked = ['_section' => 'security', 'step_up' => 'sensitive'];
        $stored = [config('auth.elevation_ttl'), config('auth.elevation_max'), config('auth.elevation_moderation_ttl')];

        $short = $this->save(
            $asked
            + [
                'elevation_ttl' => '7200',
                'elevation_max' => '3600',
                'elevation_moderation_ttl' => '43200',
            ],
        );
        $often = $this->save(
            $asked
            + [
                'elevation_ttl' => '900',
                'elevation_max' => '86400',
                'elevation_moderation_ttl' => '43200',
            ],
        );

        self::assertFalse($short->isOk());
        self::assertSame(['elevation_max'], self::refusedFields($short));
        self::assertFalse($often->isOk());
        self::assertSame(['elevation_moderation_ttl'], self::refusedFields($often));
        self::assertSame($stored, [
            config('auth.elevation_ttl'),
            config('auth.elevation_max'),
            config('auth.elevation_moderation_ttl'),
        ]);
    }

    public function test_a_section_is_not_refused_over_a_field_it_did_not_send(): void
    {
        $this->bootApp();
        config()->set('app.url', '');

        $result = $this->save(['_section' => 'maintenance', 'maintenance_title' => 'Back soon']);

        self::assertTrue($result->isOk());
        self::assertSame('Back soon', config('app.maintenance_title'));
    }

    public function test_an_empty_secret_keeps_the_stored_one_and_the_clear_box_removes_it(): void
    {
        $this->bootApp();
        config()->set('mail.smtp', false);
        config()->set('mail.password', 'old-secret');

        self::assertTrue($this->save(['_section' => 'mailing', 'smtp' => '0', 'password' => ''])->isOk());
        self::assertSame('old-secret', config('mail.password'));

        $cleared = $this->save(['_section' => 'mailing', 'smtp' => '0', 'password' => '', 'password__clear' => '1']);
        self::assertTrue($cleared->isOk());
        self::assertSame('', (string) config('mail.password'));
    }

    /** @return list<string> */
    private static function refusedFields(\Flute\Admin\UI\Action\ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:form.errors') {
                return array_keys($operation['payload']['errors']);
            }
        }

        return [];
    }

    /** @param array<string, mixed> $input */
    private function save(array $input): \Flute\Admin\UI\Action\ActionResult
    {
        $registry = new SettingsRegistry();
        ( new CoreSettingsProvider() )->register($registry);
        app()->bind(SettingsRegistry::class, static fn(): SettingsRegistry => $registry);

        return ( new SaveSectionAction() )(new PageContext($input, [], static fn(): bool => true));
    }
}
