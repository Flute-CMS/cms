<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Events\EventSerializer;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Wire\StudioContentSurface;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Wire\Controllers\WireFragmentController;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContentSurfaceTest extends IntegrationTestCase
{
    private const PUBLISHED_MARKER = 'CONTENT-PUBLISHED-4a71';

    private const DRAFT_MARKER = 'CONTENT-DRAFT-9c02';

    public function test_url_selects_the_document_and_absence_is_said_out_loud(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $selected = self::state($this->call($app, $surface, 'select', ['path' => '/' . $page->slug]));
            self::assertSame($page->id, $selected['page'], 'документ определяется по текущему URL');
            self::assertCount(1, $selected['blocks']);

            $withQuery = self::state($this->call($app, $surface, 'select', [
                'path' => 'https://example.test/' . $page->slug . '?studio=1',
            ]));
            self::assertSame($page->id, $withQuery['page'], 'query и хост не мешают резолву');

            $none = self::state($this->call($app, $surface, 'select', ['path' => '/not-a-document-' . uniqid()]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $none['status']);
            self::assertNotSame('', (string) ( $none['message'] ?? '' ), 'отсутствие документа сказано явно');

            user()->clearCurrentUser();
            $guest = self::state($this->call($app, $surface, 'select', ['path' => '/' . $page->slug]));
            self::assertSame(
                StudioContentSurface::STATUS_FAILED,
                $guest['status'],
                'без права sections.edit URL не резолвится в документ',
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_every_operation_mutates_the_draft_under_cas(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $state = self::state($this->call($app, $surface, 'state', ['page' => $page->id]));
            $revision = (int) $state['revision'];
            $textId = (string) $state['blocks'][0]['id'];

            $state = self::state($this->apply($app, $surface, $page->id, $revision, ['op' => 'add', 'type' => 'hero']));
            $revision = (int) $state['revision'];
            $heroId = (string) $state['blocks'][1]['id'];
            self::assertSame('hero', $state['blocks'][1]['type']);

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'add',
                'type' => 'faq',
                'after' => $heroId,
            ]));
            $revision = (int) $state['revision'];
            self::assertSame(
                ['rich-text', 'hero', 'faq'],
                array_column($state['blocks'], 'type'),
                'afterId ставит блок сразу за указанным',
            );
            $faqId = (string) $state['blocks'][2]['id'];

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'move',
                'section' => $textId,
                'after' => $faqId,
            ]));
            $revision = (int) $state['revision'];
            self::assertSame(['hero', 'faq', 'rich-text'], array_column($state['blocks'], 'type'));

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'settings',
                'section' => $heroId,
                'settings' => json_encode(['title' => 'Новый заголовок']),
            ]));
            $revision = (int) $state['revision'];
            $hero = $this->inspect($app, $surface, $page->id, $heroId);
            self::assertSame('Новый заголовок', $hero['settings']['title']);
            self::assertArrayHasKey('subtitle', $hero['settings'], 'патч не сносит остальные поля');

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'axis',
                'section' => $heroId,
                'axis' => 'width',
                'value' => 'wide',
            ]));
            $revision = (int) $state['revision'];
            self::assertSame('wide', $this->inspect($app, $surface, $page->id, $heroId)['values']['width']);
            self::assertSame(
                ['layout' => ['width' => 'wide']],
                self::draft($page->id)['sections'][0]['overrides'],
                'вид хранится дельтой',
            );

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'axis-reset',
                'section' => $heroId,
                'axis' => 'width',
            ]));
            $revision = (int) $state['revision'];
            self::assertArrayNotHasKey('overrides', self::draft($page->id)['sections'][0]);

            $known = $app->get(PresetRegistry::class)->block('hero.split');
            self::assertNotNull($known, 'тема поставляет пресет hero.split');

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'preset',
                'section' => $heroId,
                'preset' => 'hero.split',
            ]));
            $revision = (int) $state['revision'];
            self::assertSame(
                ['key' => 'hero.split', 'version' => $known->version],
                self::draft($page->id)['sections'][0]['preset'],
                'пресет хранится ссылкой, версия берётся из реестра',
            );
            self::assertSame('hero.split', $this->inspect($app, $surface, $page->id, $heroId)['preset']);

            $rejected = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'preset',
                'section' => $heroId,
                'preset' => 'hero.no-such-preset',
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $rejected['status'], 'чужой пресет не применяется');

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'visibility',
                'section' => $heroId,
                'visibility' => json_encode(['auth' => 'guest']),
            ]));
            $revision = (int) $state['revision'];
            self::assertSame(
                ['auth' => 'guest', 'roles' => [], 'device' => 'all', 'from' => null, 'to' => null],
                self::draft($page->id)['sections'][0]['visibility'],
            );

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'variant',
                'section' => $heroId,
                'variant' => 'cinematic',
            ]));
            $revision = (int) $state['revision'];
            self::assertSame('cinematic', $this->inspect($app, $surface, $page->id, $heroId)['variant']);

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'toggle',
                'section' => $faqId,
            ]));
            $revision = (int) $state['revision'];
            self::assertTrue($this->inspect($app, $surface, $page->id, $faqId)['hidden']);

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'duplicate',
                'section' => $faqId,
            ]));
            $revision = (int) $state['revision'];
            self::assertCount(4, $state['blocks']);

            $before = self::draft($page->id);
            $result = $this->apply($app, $surface, $page->id, $revision, ['op' => 'remove', 'section' => $heroId]);
            $state = self::state($result);
            $revision = (int) $state['revision'];
            self::assertCount(3, $state['blocks']);
            self::assertArrayNotHasKey('removed', $state, 'ответ на удаление не несёт сам блок');

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'document',
                'doc' => json_encode($before),
            ]));
            $revision = (int) $state['revision'];
            self::assertCount(4, $state['blocks'], 'удалённый блок возвращается целиком');

            $stale = self::state($this->apply($app, $surface, $page->id, 0, [
                'op' => 'toggle',
                'section' => $faqId,
            ]));
            self::assertSame(StudioContentSurface::STATUS_STALE, $stale['status']);
            self::assertSame($revision, (int) $stale['revision'], 'в ответе едет текущая ревизия');

            $unknown = self::state($this->apply($app, $surface, $page->id, $revision, ['op' => 'sudo-rm-rf']));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $unknown['status']);

            $published = self::state($this->call($app, $surface, 'publish', [
                'page' => $page->id,
                'revision' => $revision,
            ]));
            $revision = (int) $published['revision'];
            self::assertSame('published', $published['status']);
            $row = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame($row->draft['sections'], $row->published['sections'], 'опубликован именно черновик');

            $state = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'remove',
                'section' => $faqId,
            ]));
            $revision = (int) $state['revision'];
            self::assertTrue($state['dirty']);

            $discarded = self::state($this->call($app, $surface, 'discard', [
                'page' => $page->id,
                'revision' => $revision,
            ]));
            self::assertFalse($discarded['dirty'], 'discard возвращает черновик к опубликованному');
            $row = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame($row->published, $row->draft);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_surface_is_registered_and_publish_carries_its_own_permission(): void
    {
        $app = $this->bootApp('/');
        $surface = $app->get(StudioContentSurface::class);

        $registry = $app->get(WireRegistry::class);
        $registry->register($surface);
        self::assertSame($surface, $registry->get(StudioContentSurface::SURFACE_ID), 'id адресует поверхность');
        $granted = new PageContext(input: [], routeParams: [], authorizer: static fn(): bool => true);
        $denied = new PageContext(input: [], routeParams: [], authorizer: static fn(): bool => false);

        self::assertTrue($surface->authorize($granted));
        self::assertFalse($surface->authorize($denied), 'без sections.edit поверхность закрыта целиком');

        $actions = $surface->actions($granted);
        foreach (['select', 'state', 'op', 'discard'] as $name) {
            self::assertSame([EditTarget::PERMISSION], $actions->get($name)?->permissions(), $name);
        }

        self::assertSame(
            [EditTarget::PERMISSION, EditTarget::PUBLISH],
            $actions->get('publish')?->permissions(),
            'публикация требует отдельного права',
        );
    }

    public function test_draft_html_is_served_only_to_an_editor_in_edit_mode(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = [];

        try {
            $app->get(SectionPageService::class)->saveDraft(
                $page->id,
                self::document(self::DRAFT_MARKER, $page->slug),
                SectionPage::query()->where('id', $page->id)->fetchOne()->revision,
            );

            $guest = $this->dispatch($app, '/' . $page->slug . '?studio=1');
            self::assertSame(200, $guest->getStatusCode());
            self::assertStringContainsString(self::PUBLISHED_MARKER, (string) $guest->getContent());
            self::assertStringNotContainsString(
                self::DRAFT_MARKER,
                (string) $guest->getContent(),
                'гость всегда видит published',
            );

            $actors = $this->becomeEditor();

            $draft = $this->dispatch($app, '/' . $page->slug . '?studio=1');
            self::assertStringContainsString(self::DRAFT_MARKER, (string) $draft->getContent());
            self::assertSame('noindex, nofollow', $draft->headers->get('X-Robots-Tag'));
            self::assertStringContainsString('no-store', (string) $draft->headers->get('Cache-Control'));

            $public = $this->dispatch($app, '/' . $page->slug);
            self::assertStringContainsString(self::PUBLISHED_MARKER, (string) $public->getContent());
            self::assertStringNotContainsString(
                self::DRAFT_MARKER,
                (string) $public->getContent(),
                'без режима правки редактор тоже видит published',
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_op_answer_has_no_html_or_doc(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $state = self::state($this->call($app, $surface, 'state', ['page' => $page->id]));
            self::assertArrayNotHasKey('html', $state);
            self::assertArrayNotHasKey('doc', $state);

            $after = self::state($this->apply($app, $surface, $page->id, (int) $state['revision'], [
                'op' => 'add',
                'type' => 'faq',
            ]));
            self::assertArrayNotHasKey('html', $after);
            self::assertArrayNotHasKey('doc', $after);
            self::assertSame((int) $state['revision'] + 1, (int) $after['revision']);
            self::assertArrayHasKey('changes', $after);
            self::assertArrayHasKey('dirty', $after);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_manual_op_is_journaled_and_rewinds_both_ways(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $r0 = (int) self::state($this->call($app, $surface, 'state', ['page' => $page->id]))['revision'];
            $before = self::draft($page->id);
            $r1 = (int) self::state($this->apply($app, $surface, $page->id, $r0, [
                'op' => 'add',
                'type' => 'faq',
            ]))['revision'];
            $after = self::draft($page->id);
            self::assertNotSame($before['sections'], $after['sections']);

            $undo = self::state($this->call($app, $surface, 'rewind', [
                'page' => $page->id,
                'to' => $r0,
                'revision' => $r1,
            ]));
            self::assertSame(
                $before['sections'],
                self::draft($page->id)['sections'],
                'undo возвращает документ до операции',
            );

            $this->call($app, $surface, 'rewind', [
                'page' => $page->id,
                'to' => $r1,
                'revision' => (int) $undo['revision'],
            ]);
            self::assertSame(
                $after['sections'],
                self::draft($page->id)['sections'],
                'redo возвращает документ после операции',
            );

            $gone = self::state($this->call($app, $surface, 'rewind', [
                'page' => $page->id,
                'to' => 999999,
                'revision' => 0,
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $gone['status']);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_state_is_an_outline_and_block_answers_the_inspector(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $state = self::state($this->call($app, $surface, 'state', ['page' => $page->id]));
            self::assertSame(['title', 'slug', 'seo_title', 'description', 'noindex'], array_keys($state['meta']));
            $state = self::state($this->apply($app, $surface, $page->id, (int) $state['revision'], [
                'op' => 'add',
                'type' => 'faq',
            ]));
            self::assertArrayNotHasKey('meta', $state, 'an ordinary op answer carries no page meta');
            $node = $state['blocks'][1];
            self::assertSame(['id', 'type', 'hidden', 'system', 'variant', 'parent', 'children'], array_keys($node));
            self::assertNull($node['parent']);
            self::assertSame([], $node['children']);

            $block = $this->inspect($app, $surface, $page->id, (string) $node['id']);
            self::assertSame('faq', $block['type']);
            self::assertArrayHasKey('items', $block['settings']);
            self::assertContains('items', array_column($block['fields'], 'key'));
            self::assertArrayHasKey('compact', $block['variants']);
            self::assertNotEmpty($block['axes']);

            self::assertNull($surface->renderFragment(
                StudioContentSurface::FRAGMENT_BLOCK,
                new PageContext(
                    input: ['page' => $page->id, 'section' => 'nope'],
                    routeParams: [],
                    authorizer: static fn(): bool => true,
                ),
            ));
            self::assertNull(
                $surface->actions(new PageContext(
                    input: [],
                    routeParams: [],
                    authorizer: static fn(): bool => true,
                ))->get('block'),
                'инспектор читает блок через тело, не через HX-Trigger',
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_meta_op_refuses_an_address_another_page_holds_as_a_draft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $service = $app->get(SectionPageService::class);
        $slug = 'draft-' . bin2hex(random_bytes(4));
        $other = $service->create('Draft Owner');
        $service->saveDraft($other->id, self::document('draft', $slug), 0);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $state = self::state($this->call($app, $surface, 'state', ['page' => $page->id]));
            $refused = self::state($this->apply($app, $surface, $page->id, (int) $state['revision'], [
                'op' => 'meta',
                'title' => 'Content Surface',
                'slug' => $slug,
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $refused['status']);
            self::assertSame(__('studio-editor.pages.errors.taken'), $refused['message']);
            self::assertSame($state['revision'], $refused['revision']);

            // The owner may keep its own address.
            $own = self::state($this->call($app, $surface, 'state', ['page' => $other->id]));
            $kept = self::state($this->apply($app, $surface, $other->id, (int) $own['revision'], [
                'op' => 'meta',
                'title' => 'Draft Owner 2',
                'slug' => $slug,
            ]));
            self::assertNotSame(StudioContentSurface::STATUS_FAILED, $kept['status']);
            self::assertSame('Draft Owner 2', $kept['meta']['title']);
        } finally {
            user()->clearCurrentUser();
            SectionPage::query()->where('id', $other->id)->fetchOne()?->delete();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_css_and_variant_refusals_say_their_own_reason(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $state = self::state($this->call($app, $surface, 'state', ['page' => $page->id]));
            $revision = (int) $state['revision'];
            $denied = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'css',
                'section' => 's_text0001',
                'classes' => '',
                'css' => '& { color: red }',
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $denied['status']);
            self::assertSame(__('sections.studio.errors.css_denied'), $denied['message']);

            $unknown = self::state($this->apply($app, $surface, $page->id, $revision, [
                'op' => 'variant',
                'section' => 's_text0001',
                'variant' => 'no-such-variant',
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $unknown['status']);
            self::assertSame(__('sections.studio.errors.variant_unknown'), $unknown['message']);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_op_trigger_header_for_a_forty_block_page_stays_under_8kb(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $sections = [];
            for ($i = 0; $i < 40; $i++) {
                $sections[] = ( $i % 2 ) === 0
                    ? [
                        'id' => sprintf('s_faq%05d', $i),
                        'type' => 'faq',
                        'settings' => [
                            'title' => 'Частые вопросы о нашем игровом сервере',
                            'items' => [
                                [
                                    'question' => 'Как начать играть на сервере?',
                                    'answer' => 'Скачайте клиент и подключитесь по адресу из шапки.',
                                ],
                                [
                                    'question' => 'Есть ли привилегии?',
                                    'answer' => 'Да, загляните в магазин на главной странице.',
                                ],
                            ],
                        ],
                    ]
                    : [
                        'id' => sprintf('s_hero%04d', $i),
                        'type' => 'hero',
                        'settings' => [
                            'title' => 'Добро пожаловать на лучший сервер сообщества',
                            'subtitle' => 'Ежедневные турниры, честная игра и дружное сообщество игроков.',
                        ],
                    ];
            }
            $doc = self::document(self::DRAFT_MARKER, $page->slug);
            $doc['sections'] = $sections;
            $revision = $app->get(SectionPageService::class)->saveDraft(
                $page->id,
                $doc,
                SectionPage::query()->where('id', $page->id)->fetchOne()->revision,
            );

            $result = $this->apply($app, $surface, $page->id, $revision, [
                'op' => 'toggle',
                'section' => 's_faq00000',
            ]);
            self::assertCount(40, self::state($result)['blocks']);
            $header = (string) $app->get(EventSerializer::class)->toTriggerHeader($result);

            self::assertLessThan(8192, strlen($header), 'HX-Trigger ' . strlen($header) . ' байт');
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_zone_fragment_route_refuses_a_non_editor(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = [];
        // Boot registers wire surfaces only outside the CLI.
        $app->get(WireRegistry::class)->register($app->get(StudioContentSurface::class));
        $controller = $app->get(WireFragmentController::class);
        $input = [
            '_surface' => StudioContentSurface::SURFACE_ID,
            '_fragment' => StudioContentSurface::FRAGMENT_ZONE,
            'page' => $page->id,
        ];
        $context = static fn(): PageContext => new PageContext(
            input: $input,
            routeParams: [],
            authorizer: static fn(array $permissions): bool => user()->can($permissions),
        );

        try {
            $app->get(SectionPageService::class)->saveDraft(
                $page->id,
                self::document(self::DRAFT_MARKER, $page->slug),
                SectionPage::query()->where('id', $page->id)->fetchOne()->revision,
            );

            $guest = $controller->handle($context());
            self::assertSame(403, $guest->getStatusCode());
            self::assertStringNotContainsString(self::DRAFT_MARKER, (string) $guest->getContent());

            $actors = $this->becomeEditor();
            $editor = $controller->handle($context());
            self::assertSame(200, $editor->getStatusCode());
            self::assertStringContainsString(self::DRAFT_MARKER, (string) $editor->getContent());
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_block_fragment_carries_a_large_faq_in_the_body_not_the_header(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = [];
        $app->get(WireRegistry::class)->register($app->get(StudioContentSurface::class));
        $controller = $app->get(WireFragmentController::class);
        $input = [
            '_surface' => StudioContentSurface::SURFACE_ID,
            '_fragment' => StudioContentSurface::FRAGMENT_BLOCK,
            'page' => $page->id,
            'section' => 's_faq_big',
        ];
        $context = static fn(): PageContext => new PageContext(
            input: $input,
            routeParams: [],
            authorizer: static fn(array $permissions): bool => user()->can($permissions),
        );

        try {
            $items = [];
            for ($i = 0; $i < 8; $i++) {
                $items[] = [
                    'question' => 'Как начать играть на нашем сервере номер ' . $i . '?',
                    'answer' => str_repeat('Скачайте клиент и подключитесь по адресу из шапки <b>сайта</b>. ', 3),
                ];
            }
            $doc = self::document(self::DRAFT_MARKER, $page->slug);
            $doc['sections'] = [[
                'id' => 's_faq_big',
                'type' => 'faq',
                'settings' => ['title' => 'Частые вопросы', 'items' => $items],
            ]];
            $app->get(SectionPageService::class)->saveDraft(
                $page->id,
                $doc,
                SectionPage::query()->where('id', $page->id)->fetchOne()->revision,
            );

            self::assertSame(403, $controller->handle($context())->getStatusCode());

            $actors = $this->becomeEditor();
            $response = $controller->handle($context());
            $body = (string) $response->getContent();
            self::assertSame(200, $response->getStatusCode());
            self::assertFalse($response->headers->has('HX-Trigger'), 'инспектор не идёт через заголовок');
            self::assertStringNotContainsString('<', $body, 'тело инертно при прямом открытии (text/html)');
            $answer = json_decode($body, true);
            self::assertCount(8, $answer['block']['settings']['items']);
            self::assertStringStartsWith('Как начать', $answer['block']['settings']['items'][0]['question']);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_zone_fragment_renders_the_draft_page_body_with_page_css(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app);
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);

        try {
            $doc = self::document(self::DRAFT_MARKER, $page->slug);
            $doc['meta']['css'] = '.x{color:red}';
            $app->get(SectionPageService::class)->saveDraft(
                $page->id,
                $doc,
                SectionPage::query()->where('id', $page->id)->fetchOne()->revision,
            );
            $context = new PageContext(
                input: ['page' => $page->id],
                routeParams: [],
                authorizer: static fn(): bool => true,
            );
            $html = (string) $surface->renderFragment(StudioContentSurface::FRAGMENT_ZONE, $context);

            self::assertStringContainsString(self::DRAFT_MARKER, $html);
            self::assertStringContainsString('<style data-fs-page-css>', $html);
            $revision = SectionPage::query()->where('id', $page->id)->fetchOne()->revision;
            self::assertStringStartsWith('<template data-fs-revision="' . $revision . '"></template>', $html);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $actors);
        }
    }

    public function test_zone_fragment_refuses_unknown_id_and_unknown_target(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioContentSurface::class);
        $context = static fn(array $input): PageContext => new PageContext(
            input: $input,
            routeParams: [],
            authorizer: static fn(): bool => true,
        );

        try {
            self::assertNull($surface->renderFragment('other', $context(['page' => 1])));
            self::assertNull($surface->renderFragment(StudioContentSurface::FRAGMENT_ZONE, $context([
                'page' => 99999999,
            ])));
            self::assertNull($surface->renderFragment(StudioContentSurface::FRAGMENT_ZONE, $context([
                'zone' => 'no.such-' . uniqid(),
            ])));
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, null, $actors);
        }
    }

    private function apply(App $app, StudioContentSurface $surface, int $pageId, int $revision, array $fields)
    {
        return $this->call($app, $surface, 'op', $fields + ['page' => $pageId, 'revision' => $revision]);
    }

    private function call(App $app, StudioContentSurface $surface, string $action, array $input): ActionResult
    {
        $context = new PageContext(input: $input, routeParams: [], authorizer: static fn(): bool => true);
        $descriptor = $surface->actions($context)->get($action);
        self::assertNotNull($descriptor, "экшен {$action} не зарегистрирован");

        return $descriptor->run($context, static fn(string $class) => $app->get($class));
    }

    private static function state(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioContentSurface::EVENT_STATE) {
                return (array) $operation['payload'];
            }
        }

        self::fail('поверхность не отдала состояние');
    }

    private function inspect(App $app, StudioContentSurface $surface, int $pageId, string $id): array
    {
        $json = $surface->renderFragment(
            StudioContentSurface::FRAGMENT_BLOCK,
            new PageContext(
                input: ['page' => $pageId, 'section' => $id],
                routeParams: [],
                authorizer: static fn(): bool => true,
            ),
        );
        $answer = is_string($json) ? json_decode($json, true) : null;

        if (!is_array($answer) || !is_array($answer['block'] ?? null)) {
            self::fail("блок {$id} не найден");
        }

        return $answer['block'];
    }

    private static function draft(int $pageId): array
    {
        return SectionPage::query()->where('id', $pageId)->fetchOne()->draft;
    }

    private static function document(string $marker, ?string $slug): array
    {
        return [
            'version' => 2,
            'meta' => ['title' => 'Content Surface', 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [
                [
                    'id' => 's_text0001',
                    'type' => 'rich-text',
                    'settings' => ['content' => '<p>' . $marker . '</p>'],
                ],
            ],
        ];
    }

    private function publishPage(App $app): SectionPage
    {
        $service = $app->get(SectionPageService::class);
        $slug = 'content-' . bin2hex(random_bytes(4));
        $page = $service->create('Content Surface');
        $service->publish($page->id, $service->saveDraft($page->id, self::document(self::PUBLISHED_MARKER, $slug), 0));

        $fresh = SectionPage::query()->where('id', $page->id)->fetchOne();
        self::assertInstanceOf(SectionPage::class, $fresh);

        return $fresh;
    }

    /** @return array{0: User, 1: Role, 2: Permission} */
    private function becomeEditor(): array
    {
        $permission = Permission::query()->where(['name' => EditTarget::PERMISSION])->fetchOne();
        if (!$permission instanceof Permission) {
            $permission = new Permission();
            $permission->name = EditTarget::PERMISSION;
            $permission->desc = EditTarget::PERMISSION;
            $permission->save();
        }

        $role = new Role();
        $role->name = 'phpunit_content_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Content Editor';
        $user->email = 'phpunit_content_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$user, $role];
    }

    private function dispatch(App $app, string $uri)
    {
        $request = FluteRequest::create($uri, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function cleanup(App $app, ?SectionPage $page, array $actors): void
    {
        foreach ($actors as $actor) {
            if ($actor instanceof User && isset($actor->id)) {
                User::query()->where('id', $actor->id)->fetchOne()?->delete();
            }
        }
        foreach ($actors as $actor) {
            if ($actor instanceof Role && isset($actor->id)) {
                Role::query()->where('id', $actor->id)->fetchOne()?->delete();
            }
        }
        if ($page !== null) {
            SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
        }

        $app->get(SlugMap::class)->invalidate();
    }
}
