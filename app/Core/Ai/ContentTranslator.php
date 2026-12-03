<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

/**
 * Translates admin-authored texts from one site language into others; ask only while ai()->available().
 * Results keep the source's placeholders, links and markup; untrusted texts are counted as rejected.
 */
interface ContentTranslator
{
    /**
     * @param list<array{key: string, text: string, format: string, targets: list<string>}> $items
     * @return array{results: array<string, array<string, string>>, rejected: int}
     * @throws \Throwable the provider's failure — classify it with AiFailure
     */
    public function translate(string $source, array $items): array;
}
