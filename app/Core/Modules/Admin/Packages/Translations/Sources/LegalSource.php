<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Flute\Core\Legal\LegalDocuments;
use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Localization\TranslatableText;
use InvalidArgumentException;

/**
 * Legal documents the admin rewrote; untouched ones follow the shipped templates and need no translation.
 */
final class LegalSource implements TranslatableSource
{
    public function __construct(
        private readonly LegalDocuments $documents,
    ) {
    }

    public function key(): string
    {
        return 'legal';
    }

    public function label(): string
    {
        return __('admin-translations.sources.legal');
    }

    public function permission(): string
    {
        return 'admin.pages';
    }

    public function texts(): iterable
    {
        foreach (LegalDocuments::DOCUMENTS as $document) {
            if ($this->documents->isCustomized($document)) {
                yield new TranslatableText(
                    $document,
                    $this->documents->title($document),
                    $this->documents->stored($document),
                    'markdown',
                    (string) url('/admin/pages/legal') . '#tab-'
                        . array_search($document, LegalDocuments::DOCUMENTS, true),
                );
            }
        }
    }

    public function write(string $id, array $map): void
    {
        if (!LegalDocuments::exists($id)) {
            throw new InvalidArgumentException('Unknown legal document ' . $id);
        }

        $all = [];
        foreach (LocaleText::locales() as $locale) {
            $all[$locale] = $map[$locale] ?? '';
        }

        $this->documents->save($id, $all, $this->documents->slug($id));
    }
}
