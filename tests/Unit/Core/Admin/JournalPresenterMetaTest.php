<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Tests\Support\FluteTestCase;

final class JournalPresenterMetaTest extends FluteTestCase
{
    public function test_credentials_nested_inside_a_payload_value_are_not_shown(): void
    {
        $meta = JournalPresenter::meaningfulMeta([
            'input' => [
                'smtp' => ['host' => 'mail.example.test', 'password' => 'hunter2', 'auth' => ['api_key' => 'k1']],
            ],
        ]);

        self::assertStringContainsString('mail.example.test', $meta['smtp']);
        self::assertStringNotContainsString('hunter2', $meta['smtp']);
        self::assertStringNotContainsString('k1', $meta['smtp']);
    }

    public function test_a_moment_is_shown_in_the_site_zone_whatever_zone_it_came_in(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Moscow');

        try {
            $fromDatabase = JournalPresenter::when(
                new DateTimeImmutable('2020-01-02 18:51:00', new DateTimeZone('UTC')),
            );
            $fresh = JournalPresenter::when(new DateTimeImmutable('2020-01-02 21:52:00'));
        } finally {
            date_default_timezone_set($zone);
        }

        self::assertSame(['21:51', '21:52'], [$fromDatabase['time'], $fresh['time']]);
    }
}
