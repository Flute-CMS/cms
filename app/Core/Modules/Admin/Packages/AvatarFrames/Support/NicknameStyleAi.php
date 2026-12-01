<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Support;

/**
 * "Generate with AI" in the nickname-style form: style variants, each already passed through
 * NicknameStyleCss and a contrast check. Bound by the AI implementation; ask only while `ai()->available()`.
 */
interface NicknameStyleAi
{
    /**
     * @param list<string> $colors
     * @return list<array{name: string, slug: string, css: string, halo: bool}>
     * @throws \Throwable the provider's failure
     */
    public function generate(
        string $prompt,
        array $colors = [],
        string $refine = '',
        string $base = '',
        string $locale = 'en',
    ): array;
}
