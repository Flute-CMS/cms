<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Translate;

use Closure;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * The texts of one page or zone DRAFT. Translations go into the document's overlay, marked `ai` until accepted, and publish only with the draft.
 * The source language is the script the texts are written in, not necessarily the site default.
 */
final class DocumentUnit implements TranslationUnit
{
    /**
     * @param Closure(): array{doc: array, revision: int} $load fresh draft
     * @param Closure(array, int): int $save CAS write of the draft, returns the new revision
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly Closure $load,
        private readonly Closure $save,
        private readonly SectionRegistry $registry,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return $this->label;
    }

    /**
     * The language a document is written in: its texts' script, else the site default.
     *
     * @mago-ignore analysis:less-specific-nested-argument-type — untyped JSON / container data, narrowed where read
     */
    public static function sourceOf(array $texts): string
    {
        $sample = mb_substr(implode(' ', array_column($texts, 'text')), 0, 4000);

        return LocaleText::scriptLocale(strip_tags($sample), LocaleText::locales()) ?? LocaleText::defaultLocale();
    }

    /** @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read */
    public function missing(array $targets): array
    {
        $doc = ( $this->load )()['doc'];
        $texts = DocumentTranslations::texts($doc, $this->registry);
        $source = self::sourceOf($texts);
        $overlay = is_array($doc[DocumentTranslations::KEY] ?? null) ? $doc[DocumentTranslations::KEY] : [];
        $out = [];

        foreach ($texts as $key => $row) {
            $needed = [];

            foreach ($targets as $locale) {
                $entry = $overlay[$locale][$key] ?? null;

                if (
                    $locale !== $source
                    && ( !is_array($entry) || DocumentTranslations::state($entry, $row['text']) === 'stale' )
                ) {
                    $needed[] = $locale;
                }
            }

            if ($needed !== []) {
                $out[] = [
                    'key' => $key,
                    'text' => $row['text'],
                    'format' => $row['format'],
                    'source' => $source,
                    'targets' => $needed,
                ];
            }
        }

        return $out;
    }

    /** @mago-ignore analysis:mixed-array-assignment — untyped JSON / container data, narrowed where read */
    public function write(array $results, array $sources): int
    {
        $state = ( $this->load )();
        $doc = $state['doc'];
        $texts = DocumentTranslations::texts($doc, $this->registry);
        $count = 0;

        foreach ($results as $key => $byLocale) {
            // The source changed while the model was working: this translation is already stale.
            if (!isset($texts[$key]) || $texts[$key]['text'] !== ( $sources[$key] ?? null )) {
                continue;
            }

            foreach ($byLocale as $locale => $text) {
                $doc[DocumentTranslations::KEY][$locale][$key] = [
                    't' => $text,
                    'h' => DocumentTranslations::hash($texts[$key]['text']),
                    'ai' => 1,
                ];
                $count++;
            }
        }

        if ($count > 0) {
            ( $this->save )($doc, $state['revision']);
        }

        return $count;
    }

    /**
     * Review rows for one language: every text with its translation state.
     *
     * @return list<array{key: string, node: string, source: string, text: string, state: string, format: string}>
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public function review(string $locale): array
    {
        $doc = ( $this->load )()['doc'];
        $overlay = is_array($doc[DocumentTranslations::KEY][$locale] ?? null)
            ? $doc[DocumentTranslations::KEY][$locale]
            : [];
        $rows = [];

        foreach (DocumentTranslations::texts($doc, $this->registry) as $key => $row) {
            $entry = $overlay[$key] ?? null;
            $rows[] = [
                'key' => $key,
                'node' => $row['node'],
                'source' => $row['text'],
                'text' => is_array($entry) ? (string) ( $entry['t'] ?? '' ) : '',
                'state' => is_array($entry) ? DocumentTranslations::state($entry, $row['text']) : 'missing',
                'format' => $row['format'],
            ];
        }

        return $rows;
    }

    /**
     * Accept a translation as checked: with $text it is also replaced; `null` key = every
     * AI entry of the language. Returns the new revision, or null when nothing changed.
     *
     * @mago-ignore analysis:mixed-array-assignment — untyped JSON / container data, narrowed where read
     */
    public function accept(string $locale, ?string $key, ?string $text): ?int
    {
        $state = ( $this->load )();
        $doc = $state['doc'];
        $texts = DocumentTranslations::texts($doc, $this->registry);
        $entries = is_array($doc[DocumentTranslations::KEY][$locale] ?? null)
            ? $doc[DocumentTranslations::KEY][$locale]
            : [];
        $keys = $key === null ? array_keys($entries) : [$key];
        $changed = false;

        foreach (array_map('strval', $keys) as $one) {
            if (!isset($texts[$one])) {
                continue;
            }

            /** @var array<string, mixed> $entry */
            $entry = is_array($entries[$one] ?? null) ? $entries[$one] : ['t' => '', 'h' => ''];

            if ($text !== null) {
                $entry['t'] = $text;
            } elseif (( $entry['t'] ?? '' ) === '') {
                continue;
            }

            // Checked by a person against today's source: no longer AI, no longer stale.
            $entry['h'] = DocumentTranslations::hash($texts[$one]['text']);
            unset($entry['ai']);
            $doc[DocumentTranslations::KEY][$locale][$one] = $entry;
            $changed = true;
        }

        return $changed ? ( $this->save )($doc, $state['revision']) : null;
    }
}
