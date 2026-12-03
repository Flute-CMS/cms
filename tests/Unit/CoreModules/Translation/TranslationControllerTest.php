<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Translation\Fixtures\TestableTranslationController;
use Symfony\Component\HttpFoundation\JsonResponse;

final class TranslationControllerTest extends FluteTestCase
{
    public function test_malformed_translations_payload_returns_validation_error(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => 'not-an-array',
        ]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['error' => 'Translations is required'], $this->decodeJson($response));
        self::assertSame([], $controller->translationCalls);
    }

    public function test_replacements_are_limited_to_scalar_values(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => [
                [
                    'phrase' => 'welcome.user',
                    'replace' => [
                        'name' => 'Alex',
                        'count' => 3,
                        'enabled' => false,
                        'nested' => ['bad'],
                        'object' => (object) ['name' => 'bad'],
                        'null' => null,
                    ],
                    'locale' => 'en',
                ],
            ],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            [
                [
                    'key' => 'welcome.user',
                    'result' => 'translated:welcome.user:en',
                ],
            ],
            $this->decodeJson($response),
        );
        self::assertSame(
            [
                'name' => 'Alex',
                'count' => '3',
                'enabled' => '',
            ],
            $controller->translationCalls[0]['replacements'],
        );
    }

    public function test_invalid_locale_falls_back_to_current_locale(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => [
                [
                    'phrase' => 'welcome.user',
                    'locale' => 'unknown-locale',
                ],
            ],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ru', $controller->translationCalls[0]['locale']);
        self::assertSame('translated:welcome.user:ru', $this->decodeJson($response)[0]['result']);
    }

    public function test_client_id_is_echoed_for_batch_mapping(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => [
                [
                    'clientId' => 'ru_welcome.user_name.alex',
                    'phrase' => 'welcome.user',
                    'replace' => ['name' => 'Alex'],
                    'locale' => 'ru',
                ],
            ],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ru_welcome.user_name.alex', $this->decodeJson($response)[0]['clientId']);
    }

    public function test_oversized_batch_is_rejected(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => array_fill(0, 101, ['phrase' => 'welcome.user']),
        ]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['error' => 'Too many translations requested'], $this->decodeJson($response));
        self::assertSame([], $controller->translationCalls);
    }

    public function test_overlong_phrase_keys_are_skipped(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => [
                ['phrase' => str_repeat('a', 256)],
                ['phrase' => 'valid.key'],
            ],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $controller->translationCalls);
        self::assertSame('valid.key', $controller->translationCalls[0]['key']);
    }

    public function test_entries_without_phrase_are_skipped(): void
    {
        $controller = new TestableTranslationController();

        $response = $controller->translate(FluteRequest::create('/api/translate', 'POST', [
            'translations' => [
                ['replace' => ['name' => 'Alex']],
                ['phrase' => ''],
                'scalar-entry',
                ['phrase' => 'valid.key'],
            ],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            [
                [
                    'key' => 'valid.key',
                    'result' => 'translated:valid.key:ru',
                ],
            ],
            $this->decodeJson($response),
        );
        self::assertCount(1, $controller->translationCalls);
    }

    private function decodeJson(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true);

        self::assertIsArray($payload);

        return $payload;
    }
}
