<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorRegistry;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Theme\ThemeManager;

final class SkinEditor
{
    public const CONTROLS = [
        'accent' => ['accent'],
        'radius' => ['radius.scale'],
        'density' => ['density'],
        'fontBody' => ['font.body'],
        'fontDisplay' => ['font.display'],
    ];

    public const FONT_CONTROLS = [
        'fontBody' => 'font.body',
        'fontDisplay' => 'font.display',
    ];

    public const CORE = [SkinAxes::IMAGE => SkinAxes::DEFAULT_IMAGE];

    public function __construct(
        private SiteLayers $layers,
        private PresetRegistry $presets,
        private SkinResolver $resolver,
        private FontRegistry $fonts,
        private DecorRegistry $packs,
        private DecorInstaller $installer,
        private ?bool $oneScheme = null,
    ) {
    }

    public function state(): array
    {
        $row = $this->layers->get('theme');
        $skin = self::skin($row['draft']);
        $preset = $this->presets->resolve($this->presetKey($skin));
        $pack = $this->packs->resolve($this->packKey($skin));
        $values = $preset->values ?? [];
        $shapes = $pack->skin ?? [];
        $delta = $this->delta($skin);
        $resolved = $this->resolver->resolve(self::CORE, $values, $shapes, $delta);

        return [
            'revision' => $row['revision'],
            'preset' => $preset?->key,
            'pack' => $pack?->key,
            'base' => $this->resolver->resolve(self::CORE, $values, $shapes, [])['values'],
            'delta' => $delta,
            'values' => $resolved['values'],
            'decor' => $pack->decor ?? [],
            'locked' => $pack?->locks() ?? [],
            'journal' => $resolved['journal'],
            'changed' => $this->changed($delta),
            'published' => $this->valuesOf(self::skin($row['published'])),
            'dirty' => $row['revision'] !== $row['publishedRevision'],
        ];
    }

    public function payload(): array
    {
        $state = $this->state();

        return [
            'revision' => $state['revision'],
            'preset' => $state['preset'],
            'pack' => $state['pack'],
            'locked' => $state['locked'],
            'vars' => self::vars($state['values']),
            'values' => $state['values'],
            'changed' => $state['changed'],
            'dirty' => $state['dirty'],
            'fonts' => $this->fontSelection($state['values']),
            'contrast' => DesignGate::contrast($state['values']),
            'looks' => PresetLooks::of($this->presets, $this->resolver),
        ];
    }

    public function packs(): DecorRegistry
    {
        return $this->packs;
    }

    public function decorOf(array $skin): array
    {
        return $this->packs->resolve($this->packKey($skin))->decor ?? [];
    }

    /** @throws \InvalidArgumentException when the pack cannot be installed; the draft stays as it was */
    public function selectDecor(string $key, int $revision): int
    {
        $skin = $this->draft();

        if ($key === '') {
            unset($skin['decor']);
        } else {
            $pack = $this->packs->get($key);

            if ($pack === null) {
                return $revision;
            }

            $report = $this->installer->install($pack);

            // Its files were not published: the sheet would point every page at missing assets.
            if ($report['status'] === DecorInstaller::STATUS_FAIL) {
                throw new \InvalidArgumentException(
                    'decor ' . $key . ': ' . implode('; ', array_column((array) $report['errors'], 'reason')),
                );
            }

            $skin['decor'] = $pack->base();
        }

        return $this->persist($skin, $this->delta($skin), $revision);
    }

    public static function vars(array $values): array
    {
        $vars = array_fill_keys(SkinSchema::SCHEMES, []);

        foreach (SkinSchema::canonical($values) as $rawKey => $value) {
            foreach (SkinSchema::branch($value) as $scheme => $schemeValue) {
                $vars[(string) $scheme] = array_merge($vars[(string) $scheme], SkinCss::of(
                    (string) $rawKey,
                    $schemeValue,
                ));
            }
        }

        return $vars;
    }

    public function valuesOf(array $skin): array
    {
        if ($skin === []) {
            return [];
        }

        $preset = $this->presets->resolve($this->presetKey($skin));
        $pack = $this->packs->resolve($this->packKey($skin));

        return $this->resolver->resolve(
            self::CORE,
            $preset->values ?? [],
            $pack->skin ?? [],
            $this->delta($skin),
        )['values'];
    }

    public function patch(string $control, string $value, ?string $scheme, int $revision): int
    {
        $tokens = $this->tokens($control, $value);

        if ($tokens === []) {
            return $revision;
        }

        $skin = $this->draft();
        $delta = $this->delta($skin);
        $scheme = $this->oneScheme() ? null : $scheme;

        foreach ($tokens as $key => $token) {
            $delta = $this->write($delta, (string) $key, $token, $scheme);
        }

        return $this->store($skin, $delta, $revision);
    }

    /**
     * Several edits as one revision of the layer ({@see SiteLayers::once()}).
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public function once(\Closure $work): mixed
    {
        return $this->layers->once('theme', $work);
    }

    /** `$keepEdits` false: the theme replaces the owner's own edits too (the Style tab's ready themes; undo returns them). */
    public function selectPreset(string $key, int $revision, bool $keepEdits = true): int
    {
        $preset = $this->presets->get($key);

        if ($preset === null) {
            return $revision;
        }

        $skin = $this->draft();
        $delta = $keepEdits ? $this->delta($skin) : [];
        $skin['base'] = $preset->base();

        return $this->store($skin, $delta, $revision);
    }

    public function reset(?string $control, ?string $scheme, int $revision): int
    {
        $skin = $this->draft();

        if ($control === null) {
            return $this->store($skin, [], $revision);
        }

        $delta = $this->delta($skin);
        $scheme = $this->oneScheme() ? null : $scheme;

        foreach ($this->keys($control) as $key) {
            $delta = $this->resolver->reset($delta, (string) $key, $scheme);
        }

        return $this->store($skin, $delta, $revision);
    }

    public function fontSelection(array $values): array
    {
        $selection = [];

        foreach (self::FONT_CONTROLS as $control => $token) {
            $family = is_string($values[$token] ?? null) ? $this->fonts->match((string) $values[$token]) : null;
            $selection[(string) $control] = $family === null ? null : (string) $family['slug'];
        }

        return $selection;
    }

    public function presets(): PresetRegistry
    {
        return $this->presets;
    }

    /** A theme with one scheme (`scheme` in its manifest) shows only that one: a colour edit goes to both. */
    private function oneScheme(): bool
    {
        return $this->oneScheme ?? app(ThemeManager::class)->scheme() !== null;
    }

    private function tokens(string $control, string $value): array
    {
        $token = self::FONT_CONTROLS[$control] ?? null;

        if ($token !== null) {
            $family = $this->fonts->get($value);

            return $family === null ? [] : [$token => (string) $family['stack']];
        }

        $keys = $this->keys($control);

        if ($keys === []) {
            return [];
        }

        $key = (string) $keys[0];

        if (!self::structured($key)) {
            return [$key => $value];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? [$key => $decoded] : [];
    }

    private static function structured(string $key): bool
    {
        return in_array(SkinSchema::type($key), [SkinSchema::TYPE_GRADIENT, SkinSchema::TYPE_IMAGE], true);
    }

    private function keys(string $control): array
    {
        return self::CONTROLS[$control] ?? ( SkinSchema::has($control) ? [$control] : [] );
    }

    private function write(array $delta, string $key, mixed $value, ?string $scheme): array
    {
        if ($scheme === null || !SkinSchema::isSchemeAware($key) || !in_array($scheme, SkinSchema::SCHEMES, true)) {
            $delta[$key] = $value;

            return $delta;
        }

        $branch = array_key_exists($key, $delta) ? SkinSchema::branch($delta[$key]) : [];
        $branch[$scheme] = $value;
        $delta[$key] = SkinSchema::collapse($branch);

        return $delta;
    }

    private function store(array $skin, array $delta, int $revision): int
    {
        $preset = $this->presets->resolve($this->presetKey($skin));
        $pack = $this->packs->resolve($this->packKey($skin));

        return $this->persist(
            $skin,
            $this->resolver->rebase(self::CORE, $preset->values ?? [], $pack->skin ?? [], $delta),
            $revision,
        );
    }

    private function persist(array $skin, array $delta, int $revision): int
    {
        $preset = $this->presets->resolve($this->presetKey($skin));
        $clean = ['base' => $preset?->base() ?? [], 'delta' => $delta];

        if (is_array($skin['decor'] ?? null)) {
            $clean['decor'] = $skin['decor'];
        }

        return $this->layers->write('theme', $clean, $revision);
    }

    /** Changed schemes per delta token, named by its control alias where one exists (`radius`, `fontBody`). */
    private function changed(array $delta): array
    {
        $aliases = [];

        foreach (self::CONTROLS as $control => $keys) {
            $aliases[(string) $keys[0]] = (string) $control;
        }

        $changed = [];

        foreach ($delta as $key => $value) {
            if (!SkinSchema::has((string) $key)) {
                continue;
            }

            $changed[$aliases[(string) $key] ?? (string) $key] = is_array($value) && SkinSchema::isBranch($value)
                ? array_keys(SkinSchema::branch($value))
                : SkinSchema::SCHEMES;
        }

        return $changed;
    }

    private function draft(): array
    {
        return self::skin($this->layers->get('theme')['draft']);
    }

    private static function skin(array|string|null $theme): array
    {
        return is_array($theme) ? SkinPublisher::strip($theme) : [];
    }

    private function delta(array $skin): array
    {
        if (is_array($skin['delta'] ?? null)) {
            return $skin['delta'];
        }

        unset($skin['base'], $skin['decor']);

        return $skin;
    }

    private function presetKey(array $skin): ?string
    {
        $key = $skin['base']['preset'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    private function packKey(array $skin): ?string
    {
        $key = $skin['decor']['pack'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }
}
