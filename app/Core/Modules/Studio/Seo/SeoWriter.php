<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Seo;

/**
 * Proposes a search title and description from the page's own texts, plain text within PageSeo's limits. Nothing is stored.
 * Bound by the AI implementation; ask only while `ai()->available()`.
 */
interface SeoWriter
{
    /**
     * @param array<string, mixed> $doc the page draft
     * @return array{title: string, description: string}
     * @throws \Throwable the provider's failure — classify it with AiFailure
     */
    public function write(array $doc, string $siteName): array;
}
