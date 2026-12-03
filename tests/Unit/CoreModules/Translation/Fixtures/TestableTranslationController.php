<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation\Fixtures;

use Flute\Core\Modules\Translation\Controllers\TranslationController;
use Symfony\Component\HttpFoundation\JsonResponse;

final class TestableTranslationController extends TranslationController
{
    public array $translationCalls = [];

    public ?string $currentLocale = 'ru';

    public array $availableLocales = ['en', 'ru'];

    public function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    protected function translatePhrase(string $phraseKey, array $replace, ?string $locale): string
    {
        $this->translationCalls[] = [
            'key' => $phraseKey,
            'replacements' => $replace,
            'locale' => $locale,
        ];

        return 'translated:' . $phraseKey . ':' . $locale;
    }

    protected function currentLocale(): ?string
    {
        return $this->currentLocale;
    }

    protected function availableLocales(): array
    {
        return $this->availableLocales;
    }
}
