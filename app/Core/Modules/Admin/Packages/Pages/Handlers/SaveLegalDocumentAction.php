<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Pages\LegalDocumentsPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Legal\LegalDocuments;

final class SaveLegalDocumentAction
{
    private const MAX_CONTENT = 200_000;

    private const RESERVED_SLUGS = [
        'admin',
        'api',
        'wire',
        'live',
        'login',
        'logout',
        'register',
        'profile',
        'lk',
        'payment',
        'search',
        'studio',
        'install',
        'offline',
        'home',
    ];

    public function __invoke(PageContext $ctx): ActionResult
    {
        $document = (string) $ctx->input('document', '');
        if (!LegalDocuments::exists($document)) {
            return ActionResult::make()->toast(__('def.page_not_found'), 'error');
        }

        $documents = app(LegalDocuments::class);
        $slug = strtolower(trim((string) $ctx->input(LegalDocumentsPage::field('slug', $document), ''), "/ \t\n\r"));
        $posted = $ctx->input(LegalDocumentsPage::field('content', $document), '');
        $content = is_array($posted)
            ? array_map(static fn(mixed $text): string => is_scalar($text) ? (string) $text : '', $posted)
            : (string) $posted;
        $texts = is_array($content) ? $content : [$content];

        $errors = [];
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug) !== 1 || in_array($slug, self::RESERVED_SLUGS, true)) {
            $errors[LegalDocumentsPage::field('slug', $document)] = __('admin-pages.legal.slug_invalid');
        } else {
            foreach (LegalDocuments::DOCUMENTS as $other) {
                if ($other !== $document && $documents->slug($other) === $slug) {
                    $errors[LegalDocumentsPage::field('slug', $document)] = __('admin-pages.legal.slug_taken');
                }
            }
        }

        if (trim(implode('', $texts)) === '') {
            $errors[LegalDocumentsPage::field('content', $document)] = __('admin-pages.legal.content_required');
        } elseif (max([0, ...array_map('strlen', $texts)]) > self::MAX_CONTENT) {
            $errors[LegalDocumentsPage::field('content', $document)] = __('admin-pages.legal.content_too_long');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $documents->save($document, $content, $slug);

        $formId = LegalDocumentsPage::formId($document);

        return ActionResult::make()
            ->toast(__('admin-pages.legal.saved'), 'success')
            ->markClean(
                $formId,
                (new LegalDocumentsPage())
                    ->form($documents, $document)
                    ->snapshot(),
            )
            ->reload($formId);
    }
}
