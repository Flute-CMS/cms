<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Controllers;

use Flute\Admin\Packages\Translations\Sources\InterfaceSource;
use Flute\Admin\Packages\Translations\Support\LanguageDraft;
use Flute\Admin\Packages\Translations\Support\LanguageFile;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Ai\AiFailure;
use Flute\Core\Localization\Languages;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

/** The phrases of one language as a file, in and out, and Flute AI's draft of them. */
final class LanguageController extends BaseController
{
    private const LANES = 4;

    public function export(string $code): Response
    {
        if (!in_array($code, Languages::editable(), true)) {
            return $this->error(__('def.not_found'), 404);
        }

        $phrases = app(InterfaceSource::class)->phrases($code);
        $response = new Response(LanguageFile::write($phrases));
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'flute-' . $code . '.csv',
        ));

        return $response;
    }

    public function import(FluteRequest $request, string $code): Response
    {
        $file = $request->files->get('file');
        if (!in_array($code, Languages::editable(), true)) {
            return $this->json(['error' => __('def.not_found')], 404);
        }
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > LanguageFile::MAX_BYTES) {
            return $this->json(['error' => __('admin-translations.languages.import.unreadable')], 422);
        }

        try {
            $result = app(InterfaceSource::class)->import($code, LanguageFile::read($file->getPathname()));
        } catch (InvalidArgumentException) {
            return $this->json(['error' => __('admin-translations.languages.import.columns')], 422);
        }

        if ($result['saved'] > 0) {
            ( new AdminAuditRecorder() )->record('admin.translations.imported', 'translations', $code, [
                ':count' => $result['saved'],
            ]);
        }

        return $this->json(['message' => __('admin-translations.languages.import.done', [
            ':saved' => $result['saved'],
            ':skipped' => $result['skipped'],
        ])]);
    }

    public function draft(FluteRequest $request, string $code): Response
    {
        if (!ai()->available()) {
            return $this->json(['error' => __('admin.i18n.ai_unavailable')], 503);
        }
        $lane = (int) $request->input('lane', 0);
        if (!in_array($code, Languages::editable(), true) || $code === 'en' || $lane < 0 || $lane >= self::LANES) {
            return $this->json(['error' => __('def.not_found')], 404);
        }

        // Several lanes run at once: never hold the session lock through a model call.
        session()->close();
        @set_time_limit(max(30, (int) config('ai.timeout', 180)) * 2);

        try {
            return $this->json(app(LanguageDraft::class)->next(
                $code,
                $lane,
                self::LANES,
                (string) $request->input('after', ''),
            ));
        } catch (Throwable $e) {
            logs()->warning('Language draft failed: ' . $e->getMessage());

            return $this->json([
                'error' => AiFailure::notice(AiFailure::classify($e)) ?? __('admin.i18n.ai_failed'),
            ], 502);
        }
    }
}
