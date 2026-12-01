<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Controllers;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

class TranslationController extends BaseController
{
    protected const MAX_BATCH_SIZE = 100;

    protected const MAX_KEY_LENGTH = 255;

    #[Route(
        'api/translate',
        methods: 'POST',
        name: 'translation.translate',
        middleware: ['csrf', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    #[Route('admin/api/translate', methods: 'POST', name: 'translation.admin.translate', middleware: 'csrf')]
    public function translate(FluteRequest $request): JsonResponse
    {
        $translations = $request->input('translations');

        if (!$translations || !is_array($translations)) {
            return $this->json(['error' => 'Translations is required'], 422);
        }

        if (count($translations) > self::MAX_BATCH_SIZE) {
            return $this->json(['error' => 'Too many translations requested'], 422);
        }

        $result = [];

        foreach ($translations as $key => $value) {
            $phraseKey = is_array($value) ? $value['phrase'] ?? null : null;
            if (!is_string($phraseKey) || $phraseKey === '' || strlen($phraseKey) > self::MAX_KEY_LENGTH) {
                continue;
            }

            $replace = [];
            if (isset($value['replace']) && is_array($value['replace'])) {
                foreach ($value['replace'] as $rk => $rv) {
                    if (is_scalar($rv)) {
                        $replace[$rk] = (string) $rv;
                    }
                }
            }

            $locale = $this->resolveLocale($value['locale'] ?? null);

            $phrase = $this->translatePhrase($phraseKey, $replace, $locale);

            $entry = [
                'key' => $phraseKey,
                'result' => $phrase,
            ];

            if (isset($value['clientId']) && is_scalar($value['clientId'])) {
                $entry['clientId'] = (string) $value['clientId'];
            }

            $result[] = $entry;
        }

        return $this->json($result);
    }

    private function resolveLocale(mixed $locale): ?string
    {
        $fallbackLocale = $this->currentLocale();
        if (!is_string($locale) || $locale === '') {
            return $fallbackLocale;
        }

        if (!in_array($locale, $this->availableLocales(), true)) {
            return $fallbackLocale;
        }

        return $locale;
    }

    protected function translatePhrase(string $phraseKey, array $replace, ?string $locale): string
    {
        return __($phraseKey, $replace, $locale);
    }

    protected function currentLocale(): ?string
    {
        return app()->getLang();
    }

    protected function availableLocales(): array
    {
        $availableLocales = config('lang.available', []);

        return is_array($availableLocales) ? $availableLocales : [];
    }
}
