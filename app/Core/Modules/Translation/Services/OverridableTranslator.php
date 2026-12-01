<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Symfony\Component\Config\ConfigCacheFactory;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\Translator;

/**
 * Applies runtime overrides on top of every loaded catalogue, in memory only.
 * Publishing an override never leaves a stale compiled file: the compiled catalogue on disk never holds one.
 *
 * @mago-ignore analysis:non-existent-class-like,unused-property,unused-method
 */
final class OverridableTranslator extends Translator
{
    /** @var (\Closure(string): array<string, string>)|null locale => ["domain.key" => text] */
    private ?\Closure $overrides = null;

    /** @var \WeakMap<MessageCatalogueInterface, true> */
    private \WeakMap $applied;

    /** @var array<string, array<string, ?string>> locale => ["domain.key" => text before the override] */
    private array $originals = [];

    /** @var \WeakMap<MessageCatalogueInterface, array<string, true>> files already read into a catalogue */
    private \WeakMap $filled;

    /** @param array<string, mixed> $cacheVary what a compiled catalogue is specific to, besides its language */
    public function __construct(string $locale, ?string $cacheDir = null, bool $debug = false, array $cacheVary = [])
    {
        parent::__construct($locale, null, $cacheDir, $debug, $cacheVary);

        // With compiled catalogues the default factory would leave a young file uncached by OPcache.
        if ($cacheDir !== null) {
            $this->setConfigCacheFactory(new WarmingConfigCacheFactory(new ConfigCacheFactory($debug)));
        }

        $this->applied = new \WeakMap();
        $this->filled = new \WeakMap();
    }

    /** @param (\Closure(string): array<string, string>)|null $overrides */
    public function overrideWith(?\Closure $overrides): void
    {
        $this->overrides = $overrides;
        // A new source re-applies to catalogues loaded before it (their file
        // texts stay recorded in $originals from the first pass).
        $this->applied = new \WeakMap();

        foreach ($this->getCatalogues() as $catalogue) {
            $this->overlay($catalogue);
        }
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        $catalogue = parent::getCatalogue($locale);
        $this->overlay($catalogue);

        return $catalogue;
    }

    protected function loadCatalogue(string $locale): void
    {
        parent::loadCatalogue($locale);

        // A cache reset in another process can remove the compiled file between its check and its include.
        if (!( $this->catalogues[$locale] ?? null ) instanceof MessageCatalogueInterface) {
            unset($this->catalogues[$locale]);
            $this->initializeCatalogue($locale);
        }
    }

    /** Adds the texts of a file the compiled catalogue was built without; texts already there stay. */
    public function fill(string $file, string $domain, string $locale): void
    {
        $catalogue = $this->getCatalogue($locale);
        if (isset($this->filled[$catalogue][$file])) {
            return;
        }

        $this->filled[$catalogue] = ( $this->filled[$catalogue] ?? [] ) + [$file => true];

        $this->fillTexts(( new LangFileLoader() )->load($file, $locale, $domain)->all($domain), $domain, $locale);
    }

    /**
     * Adds texts to the in-memory catalogue only, never to a compiled one; texts already there (an override) stay.
     *
     * @param array<array-key, mixed> $texts
     */
    public function fillTexts(array $texts, string $domain, string $locale): void
    {
        $catalogue = $this->getCatalogue($locale);

        foreach ($texts as $id => $text) {
            if (!$catalogue->defines((string) $id, $domain)) {
                $catalogue->set((string) $id, (string) $text, $domain);
            }
        }
    }

    /** The text the files give for `domain.key`, ignoring overrides; null when no file defines it. */
    public function original(string $domain, string $id, string $locale): ?string
    {
        $catalogue = $this->getCatalogue($locale);
        $key = $domain . '.' . $id;

        if (array_key_exists($key, $this->originals[$locale] ?? [])) {
            return $this->originals[$locale][$key];
        }

        return $catalogue->has($id, $domain) ? $catalogue->get($id, $domain) : null;
    }

    private function overlay(MessageCatalogueInterface $catalogue): void
    {
        if ($this->overrides === null || isset($this->applied[$catalogue])) {
            return;
        }

        $this->applied[$catalogue] = true;
        $locale = $catalogue->getLocale();

        foreach (( $this->overrides )($locale) as $key => $text) {
            [$domain, $id] = array_pad(explode('.', (string) $key, 2), 2, '');

            if ($domain === '' || $id === '') {
                continue;
            }

            $intl = $domain . MessageCatalogue::INTL_DOMAIN_SUFFIX;
            $target = $catalogue->defines($id, $intl) ? $intl : $domain;

            if (!array_key_exists($key, $this->originals[$locale] ?? [])) {
                $this->originals[$locale][$key] = $catalogue->has($id, $domain) ? $catalogue->get($id, $domain) : null;
            }

            $catalogue->set($id, $text, $target);
        }
    }
}
