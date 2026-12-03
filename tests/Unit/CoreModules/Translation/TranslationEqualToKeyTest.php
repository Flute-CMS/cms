<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class TranslationEqualToKeyTest extends FluteTestCase
{
    public function test_a_translation_equal_to_its_key_is_kept_and_only_a_missing_one_falls_back(): void
    {
        $service = $this->service([
            'en' => ['words' => 'words'],
            'ru' => ['words' => 'слов', 'only' => 'только'],
        ]);

        self::assertSame('words', $service->trans('editor.words', [], 'en'));
        self::assertSame('только', $service->trans('editor.only', [], 'en'));
        self::assertSame('editor.missing', $service->trans('editor.missing', [], 'en'));
        self::assertSame('слов', $service->trans('editor.words', [], 'ru'));
    }

    /** @param array<string, array<string, string>> $catalogues */
    private function service(array $catalogues): TranslationService
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        foreach ($catalogues as $locale => $messages) {
            $translator->addResource('array', $messages, $locale, 'editor');
        }

        $reflection = new ReflectionClass(TranslationService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('translator')->setValue($service, $translator);
        $reflection->getProperty('primaryFallback')->setValue($service, 'ru');
        $reflection->getProperty('loadedDomains')->setValue($service, [
            'en' => ['editor' => true],
            'ru' => ['editor' => true],
        ]);

        return $service;
    }
}
