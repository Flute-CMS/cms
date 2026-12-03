<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\EmailTemplateEditPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\EmailTemplate;
use Flute\Core\Mail\EmailRenderer;
use Throwable;

/**
 * Saves every locale of one e-mail. A locale equal to its code default is not stored, so it keeps following the shipped text.
 * Warnings do not block the save; a missing or over-long subject does.
 */
final class SaveEmailTemplateAction
{
    private const MAX_BODY = 200_000;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $renderer = app(EmailRenderer::class);
        $key = (string) $ctx->routeParam('key', '');

        if ($renderer->catalog()->find($key) === null) {
            return ActionResult::make()->toast(__('admin-emails.editor.not_found'), 'error');
        }

        $drafts = [];
        $errors = [];
        $warned = false;

        foreach ($renderer->locales() as $locale) {
            $draft = [
                'subject' => trim((string) $ctx->input('subject_' . $locale, '')),
                'preheader' => trim((string) $ctx->input('preheader_' . $locale, '')),
                'body' => (string) $ctx->input('body_' . $locale, ''),
            ];

            // An empty language keeps the standard text; a new site language must not block the save.
            if ($draft['subject'] === '' && $draft['preheader'] === '' && trim(strip_tags($draft['body'])) === '') {
                continue;
            }

            foreach ($renderer->problems($key, $draft) as $problem) {
                if ($problem['level'] === 'error') {
                    $errors['subject_' . $locale] = __('admin-emails.problems.' . $problem['code']);
                } else {
                    $warned = true;
                }
            }

            if (mb_strlen($draft['subject']) > 255 || mb_strlen($draft['preheader']) > 255) {
                $errors['subject_' . $locale] = __('validator.max', [
                    'attribute' => __('admin-emails.editor.subject'),
                    'max' => 255,
                ]);
            }
            if (strlen($draft['body']) > self::MAX_BODY) {
                $errors['body_' . $locale] = __('validator.max', [
                    'attribute' => __('admin-emails.editor.body'),
                    'max' => self::MAX_BODY,
                ]);
            }

            $drafts[$locale] = $draft;
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            foreach ($drafts as $locale => $draft) {
                $this->store($renderer, $key, $locale, $draft);
            }
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(__('def.action_failed'), 'error');
        }

        return ActionResult::make()
            ->toast(
                __($warned ? 'admin-emails.editor.saved_with_warnings' : 'admin-emails.editor.saved'),
                $warned ? 'warning' : 'success',
            )
            ->markClean(EmailTemplateEditPage::FORM_ID);
    }

    /**
     * @param array{subject: string, preheader: string, body: string} $draft
     */
    private function store(EmailRenderer $renderer, string $key, string $locale, array $draft): void
    {
        $row = $renderer->override($key, $locale);

        if ($this->sameAs($draft, $renderer->catalog()->defaults($key, $locale))) {
            $row?->delete();

            return;
        }

        $row ??= new EmailTemplate();
        $row->templateKey = $key;
        $row->locale = $locale;
        $row->subject = $draft['subject'];
        $row->preheader = $draft['preheader'] !== '' ? $draft['preheader'] : null;
        $row->body = $draft['body'];
        $row->save();
    }

    /**
     * The rich-text editor re-serializes markup, so compare normalized HTML:
     * an untouched default must not turn into an override on first save.
     *
     * @param array{subject: string, preheader: string, body: string} $draft
     * @param array{subject: string, preheader: string, body: string} $default
     */
    private function sameAs(array $draft, array $default): bool
    {
        $normalize = static fn(string $html): string => trim((string) preg_replace(
            ['~<br\s*/?>~i', '~\s*(<[^>]+>)\s*~u', '~\s+~u'],
            ['<br>', '$1', ' '],
            html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ));

        return (
            $draft['subject'] === trim($default['subject'])
            && $draft['preheader'] === trim($default['preheader'])
            && $normalize($draft['body']) === $normalize($default['body'])
        );
    }
}
