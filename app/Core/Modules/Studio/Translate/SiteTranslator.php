<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Translate;

use Flute\Core\Ai\ContentTranslator;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Localization\TranslatableRegistry;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Texts\TextOverrides;

/**
 * Site translation: every store of site texts as a unit, one batch per request, so progress shows and a run can resume.
 * Already translated texts are never asked again. Translation is the admin's ContentTranslator, every reply checked.
 */
final class SiteTranslator
{
    public const BATCH_ITEMS = 20;

    public const BATCH_CHARS = 6000;

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly SectionPageService $pages,
        private readonly TextOverrides $texts,
        private readonly TranslatableRegistry $sources,
    ) {
    }

    /**
     * Units that still have something to translate.
     *
     * @param list<string> $targets
     * @param string|null $only one unit (`page:3`), null = the whole site
     * @param (callable(string): bool)|null $can the editor's rights, for admin text sources (none without)
     * @return list<array{id: string, label: string, items: int}>
     */
    public function plan(array $targets, ?string $only = null, ?callable $can = null): array
    {
        $out = [];

        foreach ($only === null ? $this->units($can) : array_filter([$this->unit($only, $can)]) as $unit) {
            $count = count($unit->missing($targets));

            if ($count > 0) {
                $out[] = ['id' => $unit->id(), 'label' => $unit->label(), 'items' => $count];
            }
        }

        return $out;
    }

    /**
     * One batch of one unit, starting after the $offset items earlier batches could not translate.
     *
     * @param list<string> $targets
     * @param (callable(string): bool)|null $can the editor's rights, for admin text sources (none without)
     * @return array{written: int, failed: int, remaining: int}
     * @throws \Throwable the provider's failure (quota, auth…) — the caller classifies it
     *
     * @mago-ignore analysis:less-specific-argument,mixed-array-index — untyped JSON / container data, narrowed where read
     */
    public function run(string $unitId, array $targets, int $offset, ?callable $can = null): array
    {
        $unit = $this->unit($unitId, $can);

        if ($unit === null) {
            return ['written' => 0, 'failed' => 0, 'remaining' => 0];
        }

        $items = array_slice($unit->missing($targets), max(0, $offset));
        $batch = self::batch($items);
        $results = [];
        $sources = [];

        foreach (self::bySource($batch) as $source => $group) {
            $results += app(ContentTranslator::class)->translate($source, $group)['results'];
        }

        foreach ($batch as $item) {
            $sources[$item['key']] = $item['text'];
        }

        $written = $results === [] ? 0 : $unit->write($results, $sources);
        // A reply the store refused is still missing: counted as failed, so the next offset skips it instead of asking again.
        $left = $results === [] ? $sources : array_flip(array_column($unit->missing($targets), 'key'));
        $failed = count(array_filter($batch, static fn(array $item): bool => isset($left[$item['key']])));

        return ['written' => $written, 'failed' => $failed, 'remaining' => count($items) - count($batch)];
    }

    /**
     * Review rows of a page and the zones around it, one language.
     *
     * @return list<array<string, string>>
     */
    public function review(int $page, string $locale): array
    {
        $rows = [];

        foreach ($this->documents() as $unit) {
            if ($unit->id() !== 'page:' . $page && !str_starts_with($unit->id(), 'zone:')) {
                continue;
            }

            foreach ($unit->review($locale) as $row) {
                $rows[] = ['unit' => $unit->id()] + $row;
            }
        }

        return $rows;
    }

    public function accept(string $unitId, string $locale, ?string $key, ?string $text): ?int
    {
        $unit = $this->unit($unitId);

        return $unit instanceof DocumentUnit ? $unit->accept($locale, $key, $text) : null;
    }

    /**
     * @param (callable(string): bool)|null $can the editor's rights, for admin text sources (none without)
     * @mago-ignore analysis:missing-magic-method — Cycle query on the entity
     */
    public function unit(string $id, ?callable $can = null): ?TranslationUnit
    {
        [$kind, $ref] = explode(':', $id, 2) + ['', ''];

        // A page or zone is loaded alone, not the whole site with it.
        if ($kind === 'page' || $kind === 'zone') {
            FreshDraft::forget();
            $row = $kind === 'page'
                ? (
                    ctype_digit($ref)
                        ? SectionPage::query()
                            ->where('id', (int) $ref)
                            ->fetchOne()
                        : null
                )
                : SectionZone::query()->where('key', $ref)->fetchOne();

            return $row instanceof SectionPage || $row instanceof SectionZone ? $this->document($row) : null;
        }

        foreach ($this->others($can) as $unit) {
            if ($unit->id() === $id) {
                return $unit;
            }
        }

        return null;
    }

    /**
     * @param (callable(string): bool)|null $can
     * @return list<TranslationUnit> pages, zones, interface phrases, admin sources
     */
    private function units(?callable $can): array
    {
        return [...$this->documents(), ...$this->others($can)];
    }

    /**
     * @param (callable(string): bool)|null $can
     * @return list<TranslationUnit> interface phrases, admin sources
     */
    private function others(?callable $can): array
    {
        $units = [new TextsUnit($this->texts, __('studio-kit.translate.unit_texts'))];

        foreach ($this->sources->all() as $source) {
            if ($can !== null && $can($source->permission())) {
                $units[] = new SourceUnit($source);
            }
        }

        return $units;
    }

    /**
     * @return list<DocumentUnit>
     *
     * @mago-ignore analysis:missing-magic-method,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function documents(): array
    {
        FreshDraft::forget();
        $units = [];

        foreach ([
            ...SectionPage::query()->orderBy('id')->fetchAll(),
            ...SectionZone::query()->orderBy('id')->fetchAll(),
        ] as $row) {
            if ($row instanceof SectionPage || $row instanceof SectionZone) {
                $units[] = $this->document($row);
            }
        }

        return $units;
    }

    /** @mago-ignore analysis:missing-magic-method — Cycle query on the entity */
    private function document(SectionPage|SectionZone $row): DocumentUnit
    {
        if ($row instanceof SectionPage) {
            $id = $row->id;

            return new DocumentUnit(
                'page:' . $id,
                $row->name,
                static function () use ($id): array {
                    FreshDraft::forget();
                    $row = SectionPage::query()->where('id', $id)->fetchOne();

                    return (
                        $row instanceof SectionPage
                            ? ['doc' => $row->draft, 'revision' => $row->revision]
                            : ['doc' => [], 'revision' => 0]
                    );
                },
                fn(array $doc, int $revision): int => $this->pages->saveDraft($id, $doc, $revision),
                $this->registry,
            );
        }

        $key = $row->key;

        return new DocumentUnit(
            'zone:' . $key,
            __('studio-kit.translate.unit_zone', ['key' => $key]),
            static function () use ($key): array {
                FreshDraft::forget();
                $row = SectionZone::query()->where('key', $key)->fetchOne();

                return (
                    $row instanceof SectionZone
                        ? ['doc' => $row->draft, 'revision' => $row->revision]
                        : ['doc' => [], 'revision' => 0]
                );
            },
            fn(array $doc, int $revision): int => $this->pages->saveZoneDraft($key, $doc, $revision),
            $this->registry,
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:invalid-type-cast — untyped JSON / container data, narrowed where read
     */
    public static function batch(array $items): array
    {
        $batch = [];
        $chars = 0;

        foreach ($items as $item) {
            $size = mb_strlen((string) $item['text']) * max(1, count((array) $item['targets']));

            if ($batch !== [] && ( count($batch) >= self::BATCH_ITEMS || ( $chars + $size ) > self::BATCH_CHARS )) {
                break;
            }

            $batch[] = $item;
            $chars += $size;
        }

        return $batch;
    }

    /**
     * @return array<string, list<array{key: string, text: string, format: string, targets: list<string>}>>
     *
     * @mago-ignore analysis:invalid-type-cast,less-specific-nested-return-statement,mixed-array-access,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function bySource(array $batch): array
    {
        $out = [];

        foreach ($batch as $item) {
            $out[(string) $item['source']][] = [
                'key' => (string) $item['key'],
                'text' => (string) $item['text'],
                'format' => (string) $item['format'],
                'targets' => array_values((array) $item['targets']),
            ];
        }

        return $out;
    }
}
