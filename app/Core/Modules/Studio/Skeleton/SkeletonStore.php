<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Theme\ThemePreview;

/**
 * Validated writes to the `skeleton` layer: one {template, css, label} per theme, since a template places one theme's parts only.
 * Every write is checked whole against the theme's contract, or refused with a reason; nothing is saved half-way.
 */
final class SkeletonStore
{
    public const LAYER = 'skeleton';

    public const MAX_THEMES = 8;

    private const LABEL_MAX = 60;

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly FrameSchema $frame,
    ) {
    }

    /**
     * An omitted half (null) keeps the draft's, else the theme's default template / no CSS.
     *
     * @return array{theme: string, before: int, after: int}
     * @throws SkeletonRefused|StaleRevisionException
     */
    public function save(?string $template, ?string $css, string $label = '', ?int $revision = null): array
    {
        $spec = $this->spec();
        $row = $this->layers->get(self::LAYER);
        $draft = self::entries($row['draft']);
        $current = $draft[$spec->theme] ?? $draft[$spec->owner] ?? null;
        $entry = $this->entry(
            $spec,
            $template ?? $current['template'] ?? $spec->template,
            $css ?? $current['css'] ?? '',
            $label !== '' ? $label : $current['label'] ?? '',
        );

        if (!isset($draft[$spec->theme]) && count($draft) >= self::MAX_THEMES) {
            throw new SkeletonRefused(
                'too many site templates (one per theme, max ' . self::MAX_THEMES . ')',
                'too_many',
                ['max' => self::MAX_THEMES],
            );
        }

        $draft[$spec->theme] = $entry;
        $before = $revision ?? $row['revision'];

        return [
            'theme' => $spec->theme,
            'before' => $before,
            'after' => $this->layers->write(self::LAYER, $draft, $before),
        ];
    }

    /**
     * Back to the theme's own Blade layout for the active theme; other themes keep theirs.
     *
     * @return array{theme: string, before: int, after: int}
     * @throws SkeletonRefused|StaleRevisionException
     */
    public function reset(?int $revision = null): array
    {
        $theme = $this->spec()->theme;
        $row = $this->layers->get(self::LAYER);
        $draft = self::entries($row['draft']);
        unset($draft[$theme]);
        $before = $revision ?? $row['revision'];

        return ['theme' => $theme, 'before' => $before, 'after' => $this->layers->write(self::LAYER, $draft, $before)];
    }

    /**
     * Puts an earlier draft back (journal recall, version restore), each entry re-checked against
     * its own theme's contract: one that no longer passes is dropped, not written raw.
     *
     * @throws StaleRevisionException
     */
    public function restore(array|string $layer, int $revision): int
    {
        $clean = [];

        foreach (self::entries($layer) as $theme => $entry) {
            $spec = $this->frame->skeleton($theme);

            if ($spec === null || count($clean) >= self::MAX_THEMES) {
                continue;
            }

            try {
                $clean[$theme] = $this->entry($spec, $entry['template'], $entry['css'], $entry['label']);
            } catch (SkeletonRefused) {
                continue;
            }
        }

        return $this->layers->write(self::LAYER, $clean, $revision);
    }

    /**
     * @return array{template: string, css: string, label: string}|null the draft entry of the active theme,
     *     else of the theme whose contract it inherits
     */
    public function draft(): ?array
    {
        $spec = $this->frame->skeleton();

        if ($spec === null) {
            return null;
        }

        $draft = self::entries($this->layers->get(self::LAYER)['draft']);

        return $draft[$spec->theme] ?? $draft[$spec->owner] ?? null;
    }

    /**
     * One entry checked exactly as stored.
     *
     * @return array{template: string, css: string, label: string}
     * @throws SkeletonRefused
     */
    public function entry(SkeletonSpec $spec, string $template, string $css, string $label): array
    {
        if (strlen($template) > SkeletonSpec::TEMPLATE_MAX) {
            throw new SkeletonRefused(
                'template too large (max ' . SkeletonSpec::TEMPLATE_MAX . ' bytes)',
                'too_large',
                ['max' => SkeletonSpec::TEMPLATE_MAX],
            );
        }

        $clean = ComponentMarkup::clean($template, $spec->attributes());
        $problem = SkeletonContract::problem($clean, $spec);

        if ($problem !== null) {
            throw $problem;
        }

        try {
            $css = trim($css) === '' ? '' : CustomCssSanitizer::sanitize($css, CustomCssSanitizer::MAX_SITE);
        } catch (\InvalidArgumentException $e) {
            throw new SkeletonRefused('css refused: ' . $e->getMessage(), 'css', ['why' => $e->getMessage()], $e);
        }

        SkeletonLint::assertMainVisible($css);

        return ['template' => $clean, 'css' => $css, 'label' => mb_substr(trim($label), 0, self::LABEL_MAX)];
    }

    /**
     * Stored entries by theme key; a key or shape that does not fit is skipped on read.
     *
     * @return array<string, array{template: string, css: string, label: string}>
     */
    public static function entries(array|string|null $layer): array
    {
        $out = [];

        foreach (is_array($layer) ? $layer : [] as $theme => $entry) {
            if (
                is_string($theme)
                && preg_match(ThemePreview::KEY_PATTERN, $theme) === 1
                && is_array($entry)
                && is_string($entry['template'] ?? null)
                && is_string($entry['css'] ?? null)
            ) {
                $out[$theme] = [
                    'template' => $entry['template'],
                    'css' => $entry['css'],
                    'label' => is_string($entry['label'] ?? null) ? $entry['label'] : '',
                ];
            }
        }

        return $out;
    }

    /** @throws SkeletonRefused */
    private function spec(): SkeletonSpec
    {
        return (
            $this->frame->skeleton() ?? throw new SkeletonRefused(
                'the active theme has no site template contract (theme.json → skeleton)',
                'no_contract',
            )
        );
    }
}
