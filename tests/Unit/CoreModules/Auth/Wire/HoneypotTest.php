<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth\Wire;

use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Auth\Wire\Honeypot;
use Flute\Tests\Support\FluteTestCase;

final class HoneypotTest extends FluteTestCase
{
    public function test_an_empty_or_missing_field_lets_a_person_through(): void
    {
        self::assertFalse(Honeypot::isTripped(PageContext::permissive([])));
        self::assertFalse(Honeypot::isTripped(PageContext::permissive([Honeypot::FIELD => ''])));
        self::assertFalse(Honeypot::isTripped(PageContext::permissive([Honeypot::FIELD => '  '])));
    }

    public function test_anything_written_into_it_trips_it(): void
    {
        self::assertTrue(Honeypot::isTripped(PageContext::permissive([Honeypot::FIELD => 'x'])));
        self::assertTrue(Honeypot::isTripped(PageContext::permissive([Honeypot::FIELD => ['x']])));
    }
}
