<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Listeners;

use Flute\Core\Listeners\HeadersListener;
use Flute\Tests\Support\FluteTestCase;

final class ContentSecurityPolicyTest extends FluteTestCase
{
    public function test_forms_stay_on_the_site_unless_a_page_names_where_its_form_goes(): void
    {
        self::assertSame(
            "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self';",
            HeadersListener::policy(),
        );
        self::assertStringEndsWith(
            "form-action 'self' https://pay.example.test:8443;",
            HeadersListener::policy('https://Pay.Example.test:8443/checkout?x=1#y'),
        );
        self::assertStringEndsWith("form-action 'self' https:;", HeadersListener::policy('https:'));
        self::assertStringEndsWith(
            "form-action 'self' com.example.app:;",
            HeadersListener::policy('com.example.app:/cb'),
        );

        foreach ([
            'javascript:alert(1)',
            'data:text/html,x',
            'https://a.test;script-src *',
            'https://a b.test/',
            '/local',
        ] as $bad) {
            self::assertStringEndsWith("form-action 'self';", HeadersListener::policy($bad), $bad);
        }
    }
}
