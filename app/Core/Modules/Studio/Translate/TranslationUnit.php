<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Translate;

/**
 * One store of site texts that the site translator fills: a page or zone draft, interface phrases, or an admin source.
 * Each unit lists what is still missing in the target languages and stores the results it is handed back.
 */
interface TranslationUnit
{
    /** `page:3`, `zone:footer.blocks`, `texts`, `source:navbar`. */
    public function id(): string;

    public function label(): string;

    /**
     * Texts still missing (or stale) in some of $targets.
     *
     * @param list<string> $targets
     * @return list<array{key: string, text: string, format: string, source: string, targets: list<string>}>
     */
    public function missing(array $targets): array;

    /**
     * Store translations; returns how many were accepted by the store's own checks.
     *
     * @param array<string, array<string, string>> $results key => locale => text
     * @param array<string, string> $sources key => source text they were made from
     */
    public function write(array $results, array $sources): int;
}
