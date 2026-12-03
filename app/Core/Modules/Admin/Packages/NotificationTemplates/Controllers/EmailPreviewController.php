<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Controllers;

use Flute\Core\Mail\EmailDocument;
use Flute\Core\Mail\EmailRenderer;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/** Live preview and test send for the e-mail editors, working on the unsaved draft. */
final class EmailPreviewController extends BaseController
{
    public function __construct(
        private readonly EmailRenderer $renderer,
    ) {
    }

    public function preview(FluteRequest $request): JsonResponse
    {
        $key = (string) $request->input('key', '');
        if ($this->renderer->catalog()->find($key) === null) {
            return $this->json(['error' => __('admin-emails.editor.not_found')], 404);
        }

        try {
            $draft = $this->draft($request);

            // Switching a template to full HTML starts from this e-mail in the current layout.
            if ($draft !== null && (string) $request->input('seed', '') === '1') {
                $locale = $this->renderer->resolveLocale((string) $request->input('locale', '') ?: null);

                return $this->json(['seed' => EmailDocument::seed($this->renderer, $key, $locale, $draft)]);
            }

            $mail = $this->mail($request, $key, $draft);
        } catch (Throwable $e) {
            logs()->warning('Email preview failed: ' . $e->getMessage());

            return $this->json(['error' => __('admin-emails.preview.failed')], 422);
        }

        return $this->json(
            $mail
            + [
                'problems' => $draft === null ? [] : $this->problems($key, $draft),
                'from' => $this->from(),
            ],
        );
    }

    public function test(FluteRequest $request): JsonResponse
    {
        $key = (string) $request->input('key', '');
        if ($this->renderer->catalog()->find($key) === null) {
            return $this->json(['error' => __('admin-emails.editor.not_found')], 404);
        }

        $to = trim((string) $request->input('to', ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return $this->json(['error' => __('admin-emails.test.invalid_email')], 422);
        }

        $mail = $this->mail($request, $key, $this->draft($request));

        if (empty(config('mail.smtp')) || trim((string) config('mail.host')) === '') {
            return $this->notSent($to, $mail, __('admin-emails.test.smtp_off'));
        }

        try {
            email()->send($to, $mail['subject'], $mail['html'], sync: true, text: $mail['text']);
        } catch (Throwable $e) {
            return $this->notSent($to, $mail, __('admin-emails.test.failed', ['reason' => $e->getMessage()]));
        }

        return $this->json(['message' => __('admin-emails.test.sent', ['email' => $to])]);
    }

    /**
     * Debug mode also returns the would-be message so a box without SMTP can check it.
     *
     * @param array{subject: string, html: string, text: string} $mail
     */
    private function notSent(string $to, array $mail, string $reason): JsonResponse
    {
        $payload = ['error' => $reason];

        if (is_debug()) {
            logs()->info('Test email not sent (debug preview)', ['to' => $to, 'subject' => $mail['subject']]);
            $payload['asSent'] = $mail + ['to' => $to, 'from' => $this->from()];
        }

        return $this->json($payload, 422);
    }

    /**
     * @param array{subject: string, preheader: string, body: string}|null $draft
     * @return array{subject: string, html: string, text: string}
     */
    private function mail(FluteRequest $request, string $key, ?array $draft): array
    {
        $layout = $request->input('layout');

        return $this->renderer->render(
            $key,
            $this->renderer->catalog()->samples($key),
            (string) $request->input('locale', '') ?: null,
            $draft,
            (string) $request->input('dark', '') === '1',
            is_array($layout) ? $layout : [],
        );
    }

    /**
     * @return array{subject: string, preheader: string, body: string}|null null = use what is stored
     */
    private function draft(FluteRequest $request): ?array
    {
        if ($request->input('body') === null) {
            return null;
        }

        return [
            'subject' => (string) $request->input('subject', ''),
            'preheader' => (string) $request->input('preheader', ''),
            'body' => (string) $request->input('body', ''),
        ];
    }

    /**
     * @param array{subject: string, preheader: string, body: string} $draft
     * @return list<array{level: string, message: string}>
     */
    private function problems(string $key, array $draft): array
    {
        return array_map(
            static fn(array $p): array => [
                'level' => $p['level'],
                'message' => __('admin-emails.problems.' . $p['code'], ['names' => implode(', ', $p['names'] ?? [])]),
            ],
            $this->renderer->problems($key, $draft),
        );
    }

    private function from(): string
    {
        $from = (string) config('mail.from');

        return $from !== ''
            ? $from
            : 'no-reply@' . ( parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost' );
    }
}
