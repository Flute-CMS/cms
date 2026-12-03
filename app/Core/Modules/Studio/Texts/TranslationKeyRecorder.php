<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Texts;

use Flute\Core\Localization\PlaceholderGuard;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Runtime\RequestMark;

/**
 * Which translation keys rendered which text in this request, so the canvas can map a visible string back to its key.
 * Handed to the editor as JSON: rendered strings are never wrapped in markup.
 */
final class TranslationKeyRecorder
{
    public const MAX_ENTRIES = 3000;

    /** Editor chrome renders inside the canvas too; its strings are not the site's. */
    private const IGNORED_DOMAINS = ['studio', 'studio-editor'];

    public const SCRIPT = 'data-studio-texts';

    private ?bool $active = null;

    private int $count = 0;

    /** @var array<string, list<string>> rendered text => keys */
    private array $texts = [];

    /** @var array<string, list<string>> pattern => keys */
    private array $patterns = [];

    private readonly RequestMark $request;

    public function __construct(
        private readonly SiteView $view,
    ) {
        $this->request = new RequestMark();
    }

    /** Asked once per request, on the first record: only an editor inside Studio gets a registry. */
    public function isActive(): bool
    {
        if ($this->request->changed()) {
            $this->active = null;
            $this->count = 0;
            $this->texts = [];
            $this->patterns = [];
        }

        return $this->active ??= $this->view->isDraft();
    }

    public function record(string $key, string $value, ?string $template = null): void
    {
        $value = trim($value);

        if ($value === '' || !$this->isActive() || $this->count >= self::MAX_ENTRIES) {
            return;
        }

        if (in_array(strstr($key, '.', true), self::IGNORED_DOMAINS, true)) {
            return;
        }

        $parameterized = $template !== null && PlaceholderGuard::placeholders($template) !== [];

        if ($parameterized) {
            $this->add($this->patterns, PlaceholderGuard::pattern(trim($template)), $key);
        } else {
            $this->add($this->texts, $value, $key);
        }
    }

    /** @return array{texts: array<string, list<string>>, patterns: list<array{re: string, keys: list<string>}>} */
    public function payload(): array
    {
        $this->isActive();
        $patterns = [];

        foreach ($this->patterns as $re => $keys) {
            $patterns[] = ['re' => $re, 'keys' => $keys];
        }

        return ['texts' => $this->texts, 'patterns' => $patterns];
    }

    /** The canvas reads this to map a double-clicked string back to its key; empty outside an editor's draft view. */
    public function script(string $locale): string
    {
        if (!$this->isActive()) {
            return '';
        }

        return (
            '<script type="application/json" '
            . self::SCRIPT
            . '>'
            . (string) json_encode(
                ['locale' => $locale] + $this->payload(),
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            )
            . '</script>'
        );
    }

    /** @param array<string, list<string>> $bucket */
    private function add(array &$bucket, string $index, string $key): void
    {
        if (in_array($key, $bucket[$index] ?? [], true)) {
            return;
        }

        $bucket[$index][] = $key;
        $this->count++;
    }
}
