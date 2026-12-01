<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\NotificationTemplates\Handlers\ResetEmailTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\SaveEmailTemplateAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\EmailTemplate;
use Flute\Core\Mail\EmailRenderer;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EmailTemplatesIntegrationTest extends IntegrationTestCase
{
    private const KEY = EmailTemplateCatalog::PASSWORD_RESET;

    public function test_override_is_per_locale_and_other_locales_keep_the_code_default(): void
    {
        $this->bootApp();
        $renderer = app(EmailRenderer::class);
        $this->clean();

        try {
            $row = new EmailTemplate();
            $row->templateKey = self::KEY;
            $row->locale = 'ru';
            $row->subject = 'Сброс для {site_name}';
            $row->preheader = 'Короткая строка';
            $row->body = '<p>Привет, {name}!</p><p>{{button:Сбросить|{url}}}</p>';
            $row->save();

            $data = ['name' => '<i>Eve</i>', 'url' => 'https://site.test/reset/t0k?e=1&x=2'];
            $ru = $renderer->render(self::KEY, $data, 'ru');

            self::assertSame('Сброс для ' . config('app.name'), $ru['subject']);
            self::assertStringContainsString('Привет, &lt;i&gt;Eve&lt;/i&gt;!', $ru['html']);
            self::assertStringNotContainsString('<i>Eve</i>', $ru['html']);
            self::assertStringContainsString('href="https://site.test/reset/t0k?e=1&amp;x=2"', $ru['html']);
            self::assertStringContainsString('Короткая строка', $ru['html']);
            self::assertStringContainsString('Сбросить: https://site.test/reset/t0k?e=1&x=2', $ru['text']);
            self::assertTrue($renderer->content(self::KEY, 'ru')['custom']);

            $en = $renderer->render(self::KEY, $data, 'en');
            self::assertSame($renderer->catalog()->defaults(self::KEY, 'en')['subject'], $en['subject']);
            self::assertFalse($renderer->content(self::KEY, 'en')['custom']);

            self::assertSame($renderer->defaultLocale(), $renderer->resolveLocale('xx'));
        } finally {
            $this->clean();
        }
    }

    public function test_save_skips_an_untouched_default_and_reset_restores_it(): void
    {
        $this->bootApp();
        $renderer = app(EmailRenderer::class);
        $this->clean();

        try {
            $default = $renderer->catalog()->defaults(self::KEY, 'en');
            // What the rich-text editor sends back for an untouched body: same text, re-serialized.
            $reserialized = str_replace('<br> ', '<br>', $default['body']);

            $result = ( new SaveEmailTemplateAction() )(PageContext::permissive([
                'subject_en' => $default['subject'],
                'preheader_en' => '',
                'body_en' => $reserialized,
                'subject_ru' => 'Своя тема',
                'preheader_ru' => '',
                'body_ru' => '<p>Свой текст {name}</p>',
            ], ['key' => self::KEY]));

            self::assertTrue($result->isOk(), (string) json_encode($result->operations(), JSON_UNESCAPED_UNICODE));
            self::assertNull($renderer->override(self::KEY, 'en'));
            self::assertSame('Своя тема', $renderer->override(self::KEY, 'ru')?->subject);

            $reset = ( new ResetEmailTemplateAction() )(PageContext::permissive(['locale' => 'ru'], [
                'key' => self::KEY,
            ]));

            self::assertTrue($reset->isOk());
            self::assertNull($renderer->override(self::KEY, 'ru'));
            self::assertFalse($renderer->content(self::KEY, 'ru')['custom']);
            self::assertSame(
                $renderer->catalog()->defaults(self::KEY, 'ru')['subject'],
                $renderer->content(self::KEY, 'ru')['subject'],
            );
        } finally {
            $this->clean();
        }
    }

    public function test_missing_subject_blocks_the_save(): void
    {
        $this->bootApp();
        $renderer = app(EmailRenderer::class);
        $this->clean();

        try {
            $result = ( new SaveEmailTemplateAction() )(PageContext::permissive([
                'subject_en' => '',
                'body_en' => '<p>x</p>',
                'subject_ru' => 'ok',
                'body_ru' => '<p>y</p>',
            ], ['key' => self::KEY]));

            self::assertFalse($result->isOk());
            self::assertNull($renderer->override(self::KEY, 'ru'));
        } finally {
            $this->clean();
        }
    }

    private function clean(): void
    {
        foreach (EmailTemplate::query()->where(['templateKey' => self::KEY])->fetchAll() as $row) {
            $row->delete();
        }
    }
}
