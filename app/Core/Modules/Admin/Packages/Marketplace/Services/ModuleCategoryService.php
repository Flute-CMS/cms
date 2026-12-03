<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Services;

class ModuleCategoryService
{
    public const CATEGORY_PAYMENT = 'payment';

    public const CATEGORY_GAME = 'game';

    public const CATEGORY_CONTENT = 'content';

    public const CATEGORY_SHOP = 'shop';

    public const CATEGORY_STEAM = 'steam';

    public const CATEGORY_UI = 'ui';

    public const CATEGORY_UTILITY = 'utility';

    /** Categories a marketplace row, tag or module.json may name. */
    public const CATEGORIES = [
        self::CATEGORY_PAYMENT,
        self::CATEGORY_GAME,
        self::CATEGORY_CONTENT,
        self::CATEGORY_SHOP,
        self::CATEGORY_STEAM,
        self::CATEGORY_UI,
        self::CATEGORY_UTILITY,
    ];

    /** @var array<string, list<string>>|null */
    private ?array $vocabulary;

    /** @param array<string, list<string>>|null $vocabulary category => words; null = `config/catalog.php` */
    public function __construct(?array $vocabulary = null)
    {
        $this->vocabulary = $vocabulary;
    }

    /**
     * Category by trust order: an explicit category, then a tag naming one, then keywords from config/catalog.php.
     * ponytail: keyword heuristic — a marketplace category field makes it exact.
     *
     * @param array<string, mixed> $module name, slug|key, description, category?, tags?
     */
    public function getModuleCategory(array $module): string
    {
        $explicit = strtolower(trim((string) ( $module['category'] ?? '' )));
        if (in_array($explicit, self::CATEGORIES, true)) {
            return $explicit;
        }

        foreach ((array) ( $module['tags'] ?? [] ) as $tag) {
            $tag = strtolower(trim(is_array($tag) ? (string) ( $tag['name'] ?? '' ) : (string) $tag));
            if (in_array($tag, self::CATEGORIES, true)) {
                return $tag;
            }
        }

        $name = mb_strtolower(implode(' ', [
            (string) ( $module['name'] ?? '' ),
            (string) ( $module['slug'] ?? '' ),
            (string) ( $module['key'] ?? '' ),
        ]));
        $description = (string) ( $module['description'] ?? '' );
        $lead = mb_strtolower(
            $this->firstSentence($description) . ' '
                . $this->firstSentence($this->getLocalizedDescription($description, 'en')),
        );

        foreach ($this->vocabulary() as $category => $words) {
            foreach ((array) $words as $word) {
                $word = mb_strtolower(trim((string) $word));
                if (
                    $word !== ''
                    && (
                        str_contains($name, $word)
                        || preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '/u', $lead) === 1
                    )
                ) {
                    return (string) $category;
                }
            }
        }

        return self::CATEGORY_UTILITY;
    }

    /** @return array<string, list<string>> category => words, in match order */
    private function vocabulary(): array
    {
        if ($this->vocabulary !== null) {
            return $this->vocabulary;
        }
        $words = function_exists('config') ? config('catalog.categories', []) : [];
        /** @var array<string, list<string>> $words */
        $words = is_array($words) ? $words : [];

        return $this->vocabulary = $words;
    }

    private function firstSentence(string $text): string
    {
        $text = trim((string) preg_replace('/[*_`#>]+/', '', $text));

        return ( preg_split('/(?<=[.!?])\s|\n/u', $text, 2) ?: [''] )[0];
    }

    public function getLocalizedDescription(string $description, ?string $lang = null): string
    {
        if (empty($description)) {
            return '';
        }

        $lang ??= app()->getLang();
        $isRussian = in_array($lang, ['ru', 'uk', 'bg']);

        $parts = preg_split('/\n{2,}/', $description) ?: [];
        if (count($parts) < 2) {
            return trim($description);
        }

        $ruParts = [];
        $enParts = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if (empty($part)) {
                continue;
            }
            if (preg_match('/[а-яА-ЯёЁіІїЇєЄґҐ]/u', $part)) {
                $ruParts[] = $part;
            } else {
                $enParts[] = $part;
            }
        }

        if ($isRussian && !empty($ruParts)) {
            return implode("\n\n", $ruParts);
        }

        if (!empty($enParts)) {
            return implode("\n\n", $enParts);
        }

        return trim($description);
    }

    public function getShortDescription(string $description, ?string $lang = null, int $maxLength = 120): string
    {
        $localized = $this->getLocalizedDescription($description, $lang);
        $localized = preg_replace('/\*\*[^*]+\*\*/', '', $localized);
        $localized = preg_replace('/^\s*(?:[-+*]\s+|-{3,}\s*$)/m', '', $localized);
        $localized = preg_replace('/[#*_`~\[\]()>]/', '', $localized);
        $localized = preg_replace('/https?:\/\/\S+/', '', $localized);
        $localized = preg_replace('/\s+/', ' ', $localized);
        $localized = trim($localized);

        if (mb_strlen($localized) > $maxLength) {
            $localized = mb_substr($localized, 0, $maxLength);
            $lastSpace = mb_strrpos($localized, ' ');
            if ($lastSpace !== false && $lastSpace > ( $maxLength * 0.7 )) {
                $localized = mb_substr($localized, 0, $lastSpace);
            }
            $localized .= '...';
        }

        return $localized;
    }
}
