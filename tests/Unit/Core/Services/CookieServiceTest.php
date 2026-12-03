<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Services\CookieService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class CookieServiceTest extends FluteTestCase
{
    public function test_set_uses_secure_request_defaults_and_exposes_local_value_immediately(): void
    {
        $service = new CookieService(FluteRequest::create('https://cms.test/account', cookies: ['theme' => 'dark']));

        self::assertSame('dark', $service->get('theme'));
        self::assertFalse($service->has('session'));

        $service->set('session', 'token', 3600);

        self::assertTrue($service->has('session'));
        self::assertSame('token', $service->get('session'));

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookie = $event->getResponse()->headers->getCookies()[0];

        self::assertSame('session', $cookie->getName());
        self::assertSame('token', $cookie->getValue());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('strict', strtolower($cookie->getSameSite()));
        self::assertGreaterThan(time() + 3500, $cookie->getExpiresTime());
    }

    public function test_set_honors_explicit_security_path_domain_and_samesite_options(): void
    {
        $service = new CookieService(FluteRequest::create('http://cms.test'));

        $service->set(
            name: 'prefs',
            value: 'compact',
            expire: 120,
            path: '/admin',
            domain: 'cms.test',
            httpOnly: false,
            sameSite: 'Lax',
            secure: true,
        );

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookie = $event->getResponse()->headers->getCookies()[0];

        self::assertSame('/admin', $cookie->getPath());
        self::assertSame('cms.test', $cookie->getDomain());
        self::assertTrue($cookie->isSecure());
        self::assertFalse($cookie->isHttpOnly());
        self::assertSame('lax', strtolower($cookie->getSameSite()));
    }

    public function test_remove_expires_cookie_and_removes_local_value(): void
    {
        $service = new CookieService(FluteRequest::create('https://cms.test'));

        $service->set('flash', 'shown');
        $service->remove('flash');

        self::assertFalse($service->has('flash'));
        self::assertNull($service->get('flash'));

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookie = $event->getResponse()->headers->getCookies()[0];

        self::assertSame('flash', $cookie->getName());
        self::assertSame('', $cookie->getValue());
        self::assertLessThan(time(), $cookie->getExpiresTime());
    }

    public function test_a_removed_request_cookie_reads_as_gone_for_the_rest_of_the_request(): void
    {
        $service = new CookieService(FluteRequest::create('https://cms.test', cookies: ['remember' => 'token']));

        $service->remove('remember');

        self::assertFalse($service->has('remember'));
        self::assertNull($service->get('remember'));
        self::assertSame('fallback', $service->get('remember', 'fallback'));
    }

    public function test_duplicate_cookie_name_overwrites_pending_cookie_without_leaking_old_value(): void
    {
        $service = new CookieService(FluteRequest::create('https://cms.test'));

        $service->set('mode', 'compact');
        $service->set('mode', 'expanded');

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookies = $event->getResponse()->headers->getCookies();

        self::assertCount(1, $cookies);
        self::assertSame('mode', $cookies[0]->getName());
        self::assertSame('expanded', $cookies[0]->getValue());
        self::assertSame('expanded', $service->get('mode'));
    }

    public function test_numeric_string_expire_is_honored_instead_of_default_thirty_days(): void
    {
        $service = new CookieService(FluteRequest::create('https://cms.test'));

        $service->set('remember_token', 'value', '600');

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookie = $event->getResponse()->headers->getCookies()[0];

        self::assertGreaterThan(time() + 500, $cookie->getExpiresTime());
        self::assertLessThan(time() + 700, $cookie->getExpiresTime());
    }

    public function test_invalid_samesite_falls_back_and_none_forces_secure_cookie(): void
    {
        $service = new CookieService(FluteRequest::create('http://cms.test'));

        $service->set('bad', 'value', sameSite: 'Bogus', secure: false);
        $service->set('cross_site', 'value', sameSite: 'none', secure: false);

        $event = new ResponseEvent(new Response());
        $service->onResponse($event);
        $cookies = $event->getResponse()->headers->getCookies();

        self::assertSame('lax', strtolower($cookies[0]->getSameSite()));
        self::assertFalse($cookies[0]->isSecure());
        self::assertSame('none', strtolower($cookies[1]->getSameSite()));
        self::assertTrue($cookies[1]->isSecure());
    }
}
