<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks\Core;

use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\FixablePublishCheck;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\DesignGate;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinSchema;

/**
 * Text contrast of the draft theme, both schemes, on the pairs the design gate
 * guards (DesignGate::PAIRS, WCAG ratios). When the accent is what fails, the
 * fix is the gate's own repair: the accent's lightness moved in OKLCH until
 * both of its pairs pass — written to the draft like a colour pick.
 */
final class ContrastCheck implements FixablePublishCheck
{
    public function __construct(
        private readonly ?SkinEditor $skins = null,
        private readonly ?SiteLayers $layers = null,
    ) {
    }

    public function key(): string
    {
        return 'contrast';
    }

    public function right(): string
    {
        return 'sections.theme';
    }

    public function run(CheckContext $context): array
    {
        if ($context->theme === []) {
            return [];
        }

        /** @var array<string, mixed> $theme */
        $theme = $context->theme;
        $issues = [];

        foreach (DesignGate::contrast($theme) as $pair) {
            $issues[] = new CheckIssue(
                CheckIssue::WARNING,
                'studio-versions.check.contrast',
                [
                    'ink' => '@studio-versions.check.token.' . str_replace('.', '_', $pair['ink']),
                    'paper' => '@studio-versions.check.token.' . str_replace('.', '_', $pair['paper']),
                    'scheme' => '@studio-versions.check.scheme.' . $pair['scheme'],
                    'ratio' => number_format($pair['ratio'], 1),
                    'target' => number_format($pair['target'], 1),
                    'value' => $pair['fix'] ?? '',
                ],
                fix: $pair['fix'] === null ? null : ['scheme' => $pair['scheme']],
                fixLabel: 'studio-versions.check.contrast_fix',
            );
        }

        return $issues;
    }

    /** The repair is computed again from the draft of now: the client names only the scheme. */
    public function fix(array $data): bool
    {
        $scheme = is_string($data['scheme'] ?? null) ? $data['scheme'] : '';

        if ($this->skins === null || $this->layers === null || !in_array($scheme, SkinSchema::SCHEMES, true)) {
            return false;
        }

        $row = $this->layers->get('theme');
        /** @var array<string, mixed> $values */
        $values = is_array($row['draft']) ? $this->skins->valuesOf($row['draft']) : [];
        $value = DesignGate::skin($values)['accent'][$scheme] ?? null;

        if ($value === null) {
            return false;
        }

        $this->skins->patch('accent', $value, $scheme, $row['revision']);

        return true;
    }
}
