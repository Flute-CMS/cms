<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Http\CspNonce;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ScriptPolicyTest extends IntegrationTestCase
{
    public function test_a_page_reports_scripts_without_its_nonce_and_a_304_keeps_the_policy_the_browser_stored(): void
    {
        $app = $this->bootApp();
        $this->request($app);
        $nonce = CspNonce::get();

        self::assertMatchesRegularExpression('#^[A-Za-z0-9+/]{22}==$#', $nonce);
        self::assertSame($nonce, CspNonce::get());
        self::assertSame(
            '<script nonce="' . $nonce . '">a()</script><SCRIPT src="/b.js" nonce="x"></SCRIPT>',
            CspNonce::sign('<script>a()</script><SCRIPT src="/b.js" nonce="x"></SCRIPT>'),
        );

        $first = $this->page();
        self::assertStringNotContainsString('script-src', (string) $first->headers->get('Content-Security-Policy'));
        self::assertSame(
            "script-src 'nonce-{$nonce}' 'strict-dynamic' 'wasm-unsafe-eval'; object-src 'none'; base-uri 'self'; report-uri /csp-report;",
            $first->headers->get('Content-Security-Policy-Report-Only'),
        );

        $this->request($app, ['HTTP_IF_NONE_MATCH' => (string) $first->getEtag()]);
        self::assertNotSame($nonce, CspNonce::get());
        $again = $this->page();

        self::assertSame(304, $again->getStatusCode(), 'the same page under a new nonce is the same page');
        self::assertFalse($again->headers->has('Content-Security-Policy'));
        self::assertFalse($again->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_an_htmx_request_renders_with_the_nonce_of_the_page_that_sent_it(): void
    {
        $app = $this->bootApp();
        $page = 'AAAAAAAAAAAAAAAAAAAAAA==';

        $this->request($app, ['HTTP_HX_REQUEST' => 'true', 'HTTP_X_FLUTE_NONCE' => $page]);
        self::assertSame($page, CspNonce::get());

        $this->request($app, ['HTTP_X_FLUTE_NONCE' => $page]);
        self::assertNotSame($page, CspNonce::get(), 'only an htmx request, which the page cache never keeps');

        $this->request($app, ['HTTP_HX_REQUEST' => 'true', 'HTTP_X_FLUTE_NONCE' => "x' 'unsafe-inline"]);
        self::assertMatchesRegularExpression('#^[A-Za-z0-9+/]{22}==$#', CspNonce::get());
    }

    public function test_enforced_the_policy_carries_the_nonce_and_joins_a_page_policy_that_says_nothing_of_scripts(): void
    {
        $app = $this->bootApp();
        $app->get(ConfigurationService::class)->set('app.csp_enforce', true);
        $app->get(ConfigurationService::class)->set('platform.cabinet_url', 'https://cabinet.example.test/connect');
        $this->request($app);

        $page = $this->page();
        self::assertStringEndsWith(
            "form-action 'self' https://cabinet.example.test; script-src 'nonce-"
            . CspNonce::get()
            . "' 'strict-dynamic' 'wasm-unsafe-eval'; report-uri /csp-report;",
            (string) $page->headers->get('Content-Security-Policy'),
        );
        self::assertFalse($page->headers->has('Content-Security-Policy-Report-Only'));

        $consent = $this->page([
            'Content-Security-Policy' => HeadersListener::policy('https://client.example.test/cb'),
        ]);
        self::assertStringContainsString(
            "form-action 'self' https://client.example.test; script-src 'nonce-",
            (string) $consent->headers->get('Content-Security-Policy'),
        );

        $own = "default-src 'none'; sandbox";
        self::assertSame(
            $own,
            $this->page(['Content-Security-Policy' => $own])->headers->get('Content-Security-Policy'),
        );
    }

    public function test_a_browser_report_is_taken_without_a_csrf_token(): void
    {
        $app = $this->bootApp(CspNonce::REPORT_PATH, 'POST');
        $request = FluteRequest::create(
            CspNonce::REPORT_PATH,
            'POST',
            server: ['CONTENT_TYPE' => 'application/csp-report', 'REMOTE_ADDR' => '198.51.100.31'],
            content: (string) json_encode(['csp-report' => [
                'blocked-uri' => 'inline',
                'violated-directive' => 'script-src-elem',
            ]]),
        );
        $app->bind(FluteRequest::class, $request);

        self::assertSame(204, $app->get(RouterInterface::class)->dispatch($request)->getStatusCode());
    }

    /** @param array<string, string> $server */
    private function request(App $app, array $server = []): void
    {
        $app->bind(FluteRequest::class, FluteRequest::create('/', 'GET', server: $server));
    }

    /** @param array<string, string> $headers */
    private function page(array $headers = []): Response
    {
        $response = new Response(
            '<!DOCTYPE html><html><body><script' . CspNonce::attribute() . '>go()</script></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8', ...$headers],
        );
        HeadersListener::onRouteResponse(new ResponseEvent($response));

        return $response;
    }
}
