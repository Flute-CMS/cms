<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Site\SiteLayers;

/**
 * Validated writes to the `blocks` layer: `type` overrides a block's look site-wide,
 * `type@name` is a forked variant. Entries = {template, css, label}; the template is
 * stored sanitized and must keep the block's contract hooks.
 */
final class BlockOverrideStore
{
    public const LAYER = 'blocks';

    public const MAX_ENTRIES = 80;

    public const MAX_CSS = 16_384;

    public const KEY_PATTERN = '/^([a-z][a-z0-9_.-]{1,60})(?:@([a-z][a-z0-9-]{1,30}))?$/';

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SectionRegistry $registry,
        private readonly VariantUsage $usage,
    ) {
    }

    /**
     * @param bool $fresh take the block out of the base sheet first (`FreshLook`): only the look's own CSS styles it
     * @return array{key: string, before: int, after: int}
     * @throws \InvalidArgumentException|StaleRevisionException
     */
    public function save(
        string $key,
        string $template,
        string $css = '',
        string $label = '',
        ?int $revision = null,
        bool $fresh = false,
    ): array {
        if ($fresh) {
            ['template' => $template, 'css' => $css] = FreshLook::of($this->parse($key)[0], $template, $css);
        }

        $entry = $this->entry($key, $template, $css, $label);
        $row = $this->layers->get(self::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];

        if (!isset($draft[$key]) && count($draft) >= self::MAX_ENTRIES) {
            throw new BlockOverrideRefused('too many block overrides (' . self::MAX_ENTRIES . ')', 'too_many', [
                'max' => self::MAX_ENTRIES,
            ]);
        }

        $draft[$key] = $entry;
        $before = $revision ?? $row['revision'];

        return ['key' => $key, 'before' => $before, 'after' => $this->layers->write(self::LAYER, $draft, $before)];
    }

    /**
     * @return array{key: string, before: int, after: int}
     * @throws \InvalidArgumentException|StaleRevisionException
     */
    public function reset(string $key, ?int $revision = null): array
    {
        [$type, $variant] = $this->parse($key);

        if ($variant !== null) {
            $this->assertUnused($type, $variant);
        }

        $row = $this->layers->get(self::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];
        unset($draft[$key]);
        $before = $revision ?? $row['revision'];

        return ['key' => $key, 'before' => $before, 'after' => $this->layers->write(self::LAYER, $draft, $before)];
    }

    /**
     * Puts an earlier draft back (journal recall, version restore), every entry re-validated.
     *
     * @throws \InvalidArgumentException when a fork still in use would disappear
     * @throws StaleRevisionException
     */
    public function restore(array|string $layer, int $revision): int
    {
        $clean = [];

        // Re-checked like a save: an entry that no longer passes is dropped, not written raw.
        foreach (BlockOverrideRenderer::entries(is_array($layer) ? $layer : []) as $key => $entry) {
            if (count($clean) >= self::MAX_ENTRIES) {
                break;
            }

            try {
                $clean[$key] = $this->entry($key, $entry['template'], $entry['css'], $entry['label']);
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        $this->keepUsedForks($clean);

        return $this->layers->write(self::LAYER, $clean, $revision);
    }

    /**
     * A discard resets the draft to the published layer.
     *
     * @throws \InvalidArgumentException when a fork still in use would disappear
     */
    public function assertDiscardable(): void
    {
        $published = $this->layers->get(self::LAYER)['published'];
        $this->keepUsedForks(is_array($published) ? $published : []);
    }

    /**
     * What a template author needs about one block type: fields, a sample model row, the parts it may place,
     * contract hooks, the default template and the draft overrides. Null for an unknown type.
     *
     * @return array{
     *     fields: list<array{key: string, type: string, label: string}>,
     *     model: array<string, mixed>,
     *     parts: list<string>,
     *     contract: array{ids: list<string>, hooks: list<string>, optional: list<string>},
     *     template: string,
     *     override: array<string, array{template: string, css: string, label: string}>,
     * }|null
     */
    public function sheet(string $type): ?array
    {
        $class = $this->registry->get($type);

        if ($class === null) {
            return null;
        }

        $settings = $class::defaultSettings();
        $data = $class::placeholderData($settings);
        $contract = $class::contract();

        return [
            'fields' => array_values(array_map(static fn($field): array => [
                'key' => $field->key(),
                'type' => $field->type(),
                'label' => __($field->labelKey()),
            ], $class::fields())),
            'model' => $class::model($settings, $data),
            'parts' => array_keys($class::parts($settings, $data, [])),
            'contract' => ['ids' => $contract->ids, 'hooks' => $contract->hooks, 'optional' => $contract->optional],
            'template' => $class::template() ?? '',
            'override' => array_filter(
                $this->drafts(),
                static fn(string $key): bool => $key === $type || str_starts_with($key, $type . '@'),
                ARRAY_FILTER_USE_KEY,
            ),
        ];
    }

    /** @return array{template: string, css: string, label: string}|null */
    public function get(string $key): ?array
    {
        return $this->drafts()[$key] ?? null;
    }

    /** @return array<string, array{template: string, css: string, label: string}> */
    public function drafts(): array
    {
        $draft = $this->layers->get(self::LAYER)['draft'];

        return BlockOverrideRenderer::entries(is_array($draft) ? $draft : []);
    }

    public function revision(): int
    {
        return $this->layers->get(self::LAYER)['revision'];
    }

    /**
     * @return array{template: string, css: string, label: string}
     * @throws \InvalidArgumentException with the reason
     */
    private function entry(string $key, string $template, string $css, string $label): array
    {
        [$type, $variant] = $this->parse($key);
        $class = $this->registry->get($type) ?? throw new BlockOverrideRefused(
            'unknown block type: ' . $type,
            'unknown_type',
            ['type' => $type],
        );

        // A fork named like a built-in variant would replace it on every page and could never be reset.
        if ($variant !== null && in_array($variant, $class::variants(), true)) {
            throw new BlockOverrideRefused(
                'variant name "'
                . $variant
                . '" is a built-in look of the block; use the key "'
                . $type
                . '" to override the built-in look',
                'builtin_variant',
                ['variant' => $variant, 'type' => $type],
            );
        }
        $contract = $class::contract();

        try {
            $clean = ComponentMarkup::clean($template, $contract->attributes());
        } catch (\InvalidArgumentException) {
            throw new BlockOverrideRefused(
                'template too large (max ' . ComponentMarkup::MAX_BYTES . ' bytes)',
                'too_large',
                ['max' => ComponentMarkup::MAX_BYTES],
            );
        }

        if (trim($clean) === '') {
            throw new BlockOverrideRefused('template is empty after sanitizing', 'empty');
        }

        $missing = $contract->missing($clean);

        if ($missing !== []) {
            throw new BlockOverrideRefused(
                'template must keep the block hooks: ' . implode(', ', $missing),
                'missing_hooks',
                ['hooks' => implode(', ', $missing)],
            );
        }

        try {
            $css = CustomCssSanitizer::sanitize($css, self::MAX_CSS);
        } catch (\InvalidArgumentException $e) {
            throw new BlockOverrideRefused(
                'css refused: ' . $e->getMessage(),
                'css_refused',
                ['why' => $e->getMessage()],
                $e,
            );
        }

        return ['template' => $clean, 'css' => $css, 'label' => mb_substr(trim($label), 0, 40)];
    }

    /** Forks are known from draft ∪ published, so only a draft-only fork missing from $next disappears. */
    private function keepUsedForks(array $next): void
    {
        $row = $this->layers->get(self::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];
        $published = is_array($row['published']) ? $row['published'] : [];

        foreach (array_keys(array_diff_key($draft, $next, $published)) as $key) {
            if (preg_match(self::KEY_PATTERN, (string) $key, $m) === 1 && isset($m[2])) {
                $this->assertUnused($m[1], $m[2]);
            }
        }
    }

    /** @throws \InvalidArgumentException naming the pages and zones that place the fork */
    private function assertUnused(string $type, string $variant): void
    {
        $pages = $this->usage->pages($type, $variant);

        if ($pages !== []) {
            throw new BlockOverrideRefused(
                'variant is used on: ' . implode(', ', $pages) . ' — switch those blocks to another variant first',
                'used_by',
                ['pages' => implode(', ', $pages)],
            );
        }
    }

    /** @return array{0: string, 1: ?string} */
    private function parse(string $key): array
    {
        if (preg_match(self::KEY_PATTERN, $key, $m) !== 1) {
            throw new BlockOverrideRefused(
                'key: "<block type>" or "<block type>@<variant>" (lowercase latin, digits, dashes)',
                'bad_key',
            );
        }

        return [$m[1], $m[2] ?? null];
    }
}
