<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Components\Forms\FormsWiring;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Webhooks\Events\WebhookEventFired;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FormsSubmitTest extends IntegrationTestCase
{
    private string $ip;

    public function test_a_guest_sends_a_form_of_a_published_block(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        FormsWiring::boot();
        $layers = $app->get(SiteLayers::class);
        $pages = $app->get(SectionPageService::class);
        $db = $app->get(DatabaseInterface::class);
        $this->ip = '203.0.113.' . random_int(1, 254);

        $stored = $db->table('site_layers')->select()->where('layer', 'components')->fetchAll()[0] ?? null;
        $row = $layers->get('components');
        $key = 'form-' . bin2hex(random_bytes(3));
        $page = null;
        /** @var list<WebhookEventFired> $heard */
        $heard = [];
        events()->addListener(WebhookEventFired::NAME, static function (WebhookEventFired $e) use (&$heard): void {
            $heard[] = $e;
        });

        try {
            $layers->publish(
                'components',
                ( is_array($row['published']) ? $row['published'] : [] )
                + [
                    $key => ComponentStore::definition([
                        'label' => 'Contact',
                        'html' =>
                            '<h2>Связаться</h2><form data-lx-form="contact">'
                                . '<label for="c-name">Имя</label><input id="c-name" name="name" required maxlength="40">'
                                . '<select name="topic"><option value="q">Вопрос</option></select>'
                                . '<button data-lx-submit>Send</button></form>',
                    ]),
                ],
                $row['revision'],
                false,
            );
            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);

            $page = $pages->create('Forms');
            $pages->publish(
                $page->id,
                $pages->saveDraft(
                    $page->id,
                    [
                        'version' => 1,
                        'meta' => [
                            'title' => 'Контакты',
                            'slug' => 'forms-' . bin2hex(random_bytes(4)),
                            'seo' => ['description' => ''],
                        ],
                        'sections' => [[
                            'id' => 'c_form01',
                            'type' => 'studio.component',
                            'settings' => ['component' => $key],
                        ]],
                    ],
                    0,
                ),
            );

            $url = '/_sections/form/page/' . $page->id . '/c_form01/contact';

            $missing = $this->post($app, $url, ['topic' => 'q']);
            self::assertSame(422, $missing->getStatusCode(), (string) $missing->getContent());
            self::assertSame(['name'], array_keys($this->body($missing)['errors'] ?? []));

            $ok = $this->post($app, $url, ['name' => 'Артём', 'topic' => 'q', 'is_admin' => '1']);
            self::assertSame(200, $ok->getStatusCode());
            self::assertTrue($this->body($ok)['ok'] ?? null);
            self::assertCount(1, $heard);
            self::assertSame('studio.form_submitted', $heard[0]->event);
            self::assertSame('contact', $heard[0]->payload['form']);
            self::assertSame('Связаться', $heard[0]->payload['title']);
            self::assertSame('c_form01', $heard[0]->payload['block']);
            self::assertSame(
                [
                    ['name' => 'name', 'label' => 'Имя', 'value' => 'Артём'],
                    ['name' => 'topic', 'label' => 'topic', 'value' => 'Вопрос'],
                ],
                $heard[0]->payload['fields'],
                'an unknown field never travels on',
            );

            $trap = $this->post($app, $url, ['name' => 'Bot', '_lx_trap' => 'http://spam.test']);
            self::assertSame(200, $trap->getStatusCode(), 'a bot is told it worked');
            self::assertCount(1, $heard, 'and nothing is sent');

            self::assertSame(
                404,
                $this->post($app, '/_sections/form/page/' . $page->id . '/c_gone01/contact', [])->getStatusCode(),
            );
            self::assertSame(
                404,
                $this->post($app, '/_sections/form/page/' . $page->id . '/c_form01/other', [])->getStatusCode(),
            );
            self::assertContains($this->post($app, $url, ['name' => 'x'], csrf: false)->getStatusCode(), [400, 403]);
            self::assertCount(1, $heard, 'a post without a token never reaches delivery');

            $sent = null;
            for ($i = 0; $i < 8 && $sent === null; $i++) {
                if ($this->post($app, $url, ['name' => 'Ещё', 'topic' => 'q'])->getStatusCode() === 429) {
                    $sent = count($heard);
                }
            }
            self::assertNotNull($sent, 'one address is held back after a few sends');
            $this->post($app, $url, ['name' => 'Ещё', 'topic' => 'q']);
            self::assertCount($sent, $heard, 'and a held back send goes nowhere');
        } finally {
            $stored === null
                ? $db->table('site_layers')->delete(['layer' => 'components'])->run()
                : $db
                    ->table('site_layers')
                    ->update(array_intersect_key($stored, ['published' => 1, 'published_revision' => 1]))
                    ->where('layer', 'components')
                    ->run();
            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);
            if ($page !== null) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    /** @param array<string, string> $fields */
    private function post(\Flute\Core\App $app, string $uri, array $fields, bool $csrf = true): Response
    {
        $token = $csrf ? ['_csrf_token' => $app->get(CsrfTokenService::class)->getToken()] : [];
        $request = FluteRequest::create($uri, 'POST', $fields + $token, server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'REMOTE_ADDR' => $this->ip,
        ]);
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    /** @return array<string, mixed> */
    private function body(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true);

        return is_array($body) ? $body : [];
    }
}
