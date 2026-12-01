<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Tests\Support\FluteTestCase;

final class JournalEventFallbackTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_an_action_no_verb_matches_reads_as_its_source_names_it(): void
    {
        self::assertSame('Уровни', JournalPresenter::event('example.level_up', 'muted', 'Уровни')['label']);
    }

    public function test_without_a_name_from_the_source_the_identifier_is_spelled_out(): void
    {
        self::assertSame('Level up', JournalPresenter::event('example.level_up')['label']);
        self::assertSame('Level up', JournalPresenter::event('example.level_up', 'muted', '')['label']);
    }

    public function test_an_object_no_phrase_names_is_spelled_out(): void
    {
        self::assertSame('Example thing', JournalPresenter::object('example_thing #7')['label']);
        self::assertSame('#7', JournalPresenter::object('example_thing #7')['id']);
        self::assertSame('Example', JournalPresenter::object('example')['label']);
    }

    public function test_account_and_catalogue_events_are_named(): void
    {
        self::assertSame(
            ['password_changed', 'created', 'logged_out', 'failed'],
            array_map(static fn(string $action): string => JournalPresenter::event($action)['label'], [
                'auth.password_changed',
                'auth.registered',
                'auth.session_terminated',
                'marketplace.module_install.failure',
            ]),
        );
    }

    public function test_what_studio_records_has_a_phrase_in_every_shipped_language(): void
    {
        $events = array_map(static fn(string $action): string => JournalPresenter::event($action)['label'], [
            'studio.publish',
            'studio.restore',
            'studio.apply',
            'studio.discard',
        ]);
        self::assertSame(['published', 'restored', 'applied', 'discarded'], $events);

        foreach (['ru', 'en', 'uk'] as $locale) {
            $phrases = require
                dirname(__DIR__, 4)
                    . "/app/Core/Modules/Admin/Packages/Logs/Resources/lang/{$locale}/admin-journal.php";
            foreach ($events as $event) {
                self::assertArrayHasKey($event, $phrases['events'], $locale);
            }
            foreach (['studio_version', 'studio_draft', 'studio_starter'] as $entity) {
                self::assertArrayHasKey($entity, $phrases['entities'], $locale);
            }
        }
    }
}
