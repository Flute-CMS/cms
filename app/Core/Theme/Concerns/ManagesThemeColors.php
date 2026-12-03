<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Concerns;

/**
 * Lazy loading and lookup of the current theme's colors.json palette.
 */
trait ManagesThemeColors
{
    protected array $colors = [];

    protected bool $colorsInitialized = false;

    public function loadColors(bool $force = false): void
    {
        if ($this->colorsInitialized && !$force) {
            return;
        }

        $this->initialize();

        $colorsPath = "{$this->themesPath}/{$this->currentTheme}/colors.json";

        $json = is_readable($colorsPath) ? file_get_contents($colorsPath) : false;

        if ($json !== false) {
            $colorsData = json_decode($json, true);
            if (is_array($colorsData)) {
                $this->colors = $colorsData;
            }
        }

        $this->colorsInitialized = true;
    }

    public function getColors(?string $mode = null): array
    {
        $this->loadColors();

        if ($mode === null || $mode === '') {
            return $this->colors;
        }

        return is_array($this->colors[$mode] ?? null) ? $this->colors[$mode] : [];
    }
}
