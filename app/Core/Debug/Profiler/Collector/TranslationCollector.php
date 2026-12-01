<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\MessageCatalogueInterface;

/**
 * Translation panel: reads the compiled catalogue, since TranslationService logs no per-request lookups.
 *
 * @see \Symfony\Component\Translation\DataCollector\TranslationDataCollector
 */
final class TranslationCollector extends AbstractDataCollector
{
    /** Cap the per-key list so a large catalogue can't bloat the stored profile. */
    private const MAX_ROWS = 250;

    public function collect(Request $request, Response $response): void
    {
        $this->setData($this->gather());
    }

    public function getName(): string
    {
        return 'translation';
    }

    public function getToolbarSegment(): ?string
    {
        if (!$this->get('available', false)) {
            return null;
        }

        return (string) $this->getInt('defined');
    }

    /** Missing keys are errors; fallback-only keys are warnings. */
    public function getStatus(): string
    {
        if ($this->getInt('missing') > 0) {
            return 'error';
        }

        return $this->getInt('fallback') > 0 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M4 5h7"></path><path d="M9 3v2c0 4.418 -2.239 8 -5 8"></path>'
            . '<path d="M5 9c0 2.144 2.952 3.908 6.7 4"></path>'
            . '<path d="M12 20l4 -9l4 9"></path><path d="M19.1 18h-6.2"></path></svg>'
        );
    }

    /** @return array<string,mixed> */
    private function gather(): array
    {
        try {
            $service = function_exists('translation') ? translation() : null;
            if (!$service instanceof TranslationService) {
                return $this->unavailable('translation service not available');
            }

            $locale = $service->getLocale();
            $catalogue = $service->getTranslator()->getCatalogue($locale);

            [$defined, $missing, $definedRows] = $this->currentLocaleMessages($catalogue, $locale);
            [$fallbackLocale, $fallbackRows] = $this->fallbackMessages($catalogue);
            $ordered = $this->orderRows($definedRows, $fallbackRows);

            return [
                'available' => true,
                'locale' => $locale,
                'fallback_locale' => $fallbackLocale,
                'domains' => array_values(array_map('strval', $catalogue->getDomains())),
                'defined' => $defined,
                'missing' => $missing,
                'fallback' => count($fallbackRows),
                'total' => count($ordered),
                'truncated' => count($ordered) > self::MAX_ROWS,
                'messages' => array_slice($ordered, 0, self::MAX_ROWS),
            ];
        } catch (\Throwable $e) {
            return $this->unavailable($e->getMessage());
        }
    }

    /**
     * @return array{0:int,1:int,2:array<int,array<string,string>>}
     */
    private function currentLocaleMessages(MessageCatalogueInterface $catalogue, string $locale): array
    {
        $defined = 0;
        $missing = 0;
        $rows = [];

        foreach ($catalogue->all() as $domain => $messages) {
            foreach ($messages as $id => $translation) {
                $blank = $translation === '' || $translation === null;
                $blank ? $missing++ : $defined++;
                $rows[] = [
                    'domain' => (string) $domain,
                    'id' => (string) $id,
                    'locale' => $locale,
                    'status' => $blank ? 'missing' : 'defined',
                ];
            }
        }

        return [$defined, $missing, $rows];
    }

    /**
     * @return array{0:string,1:array<int,array<string,string>>}
     */
    private function fallbackMessages(MessageCatalogueInterface $catalogue): array
    {
        $fallback = $catalogue->getFallbackCatalogue();
        if ($fallback === null) {
            return ['', []];
        }

        $fallbackLocale = $fallback->getLocale();
        $rows = [];
        foreach ($fallback->all() as $domain => $messages) {
            foreach ($messages as $id => $_translation) {
                if (!$catalogue->defines((string) $id, (string) $domain)) {
                    $rows[] = [
                        'domain' => (string) $domain,
                        'id' => (string) $id,
                        'locale' => $fallbackLocale,
                        'status' => 'fallback',
                    ];
                }
            }
        }

        return [$fallbackLocale, $rows];
    }

    /**
     * Missing and fallback rows come first so the MAX_ROWS cap keeps them.
     *
     * @param array<int,array<string,string>> $definedRows
     * @param array<int,array<string,string>> $fallbackRows
     * @return array<int,array<string,string>>
     */
    private function orderRows(array $definedRows, array $fallbackRows): array
    {
        $missingRows = array_values(array_filter($definedRows, static fn($r) => $r['status'] === 'missing'));
        $okRows = array_values(array_filter($definedRows, static fn($r) => $r['status'] === 'defined'));

        return array_merge($missingRows, $fallbackRows, $okRows);
    }

    /** @return array<string,mixed> */
    private function unavailable(string $reason): array
    {
        return [
            'available' => false,
            'reason' => $reason,
            'locale' => '',
            'fallback_locale' => '',
            'domains' => [],
            'defined' => 0,
            'missing' => 0,
            'fallback' => 0,
            'messages' => [],
            'truncated' => false,
            'total' => 0,
        ];
    }
}
