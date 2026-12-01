<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Support;

use Flute\Admin\Packages\Translations\Sources\InterfaceSource;
use Flute\Core\Ai\ContentTranslator;

/** Flute AI's draft of a language, a batch per request: a run shows progress, stops any time and goes on from there. */
final class LanguageDraft
{
    private const ITEMS = 30;

    private const CHARS = 4000;

    public function __construct(
        private readonly InterfaceSource $phrases,
        private readonly ContentTranslator $translator,
    ) {
    }

    /**
     * The next batch of one lane; lanes share no phrase, so several requests run at once.
     *
     * @param string $after the last phrase this lane has asked for: one the model failed is not asked again
     * @return array{saved: int, after: string, asked: int}
     * @throws \Throwable the provider's failure: classify it with AiFailure
     */
    public function next(string $locale, int $lane, int $lanes, string $after): array
    {
        $items = [];
        $chars = 0;

        foreach ($this->missing($locale) as $id => $source) {
            if (strcmp($id, $after) <= 0 || ( crc32($id) % $lanes ) !== $lane) {
                continue;
            }
            $chars += mb_strlen($source);
            if ($items !== [] && ( count($items) >= self::ITEMS || $chars > self::CHARS )) {
                break;
            }
            $items[] = [
                'key' => $id,
                'text' => $source,
                'format' => preg_match('/<[a-z][^>]*>/i', $source) === 1 ? 'html' : 'text',
                'targets' => [$locale],
            ];
        }

        if ($items === []) {
            return ['saved' => 0, 'after' => $after, 'asked' => 0];
        }

        $texts = [];
        foreach ($this->translator->translate('en', $items)['results'] as $id => $result) {
            $texts[(string) $id] = (string) ( $result[$locale] ?? '' );
        }

        return [
            'saved' => $this->phrases->import($locale, $texts)['saved'],
            'after' => $items[count($items) - 1]['key'],
            'asked' => count($items),
        ];
    }

    /** @return array<string, string> `domain.key` => English text, in key order */
    private function missing(string $locale): array
    {
        $out = [];
        foreach ($this->phrases->phrases($locale) as $id => $phrase) {
            if ($phrase['text'] === '') {
                $out[$id] = $phrase['source'];
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }
}
