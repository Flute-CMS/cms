<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Support\MotionSpec;

/**
 * Attached only when a rendered component uses a behaviour; the Studio canvas always loads it, as editor re-renders run no scripts.
 */
final class ComponentBehaviours
{
    public const SCRIPT = 'Core/Modules/Studio/Resources/assets/site/studio-component-behaviours.js';

    public const FORMS = 'Core/Modules/Studio/Resources/assets/site/studio-component-forms.js';

    private const SHEET = 'Core/Modules/Studio/Resources/assets/site/studio-component-behaviours.css';

    private const EMITTED = 'studio.components.behaviours.emitted';

    public static function assets(): string
    {
        try {
            $request = request();

            if ($request->attributes->get(self::EMITTED) === true) {
                return '';
            }

            $request->attributes->set(self::EMITTED, true);

            /** @var \Flute\Core\Template\TemplateAssets $assets */
            $assets = app(\Flute\Core\Template\TemplateAssets::class);

            // data-lx-enter is the motion runtime's entrance, which a page loads only for a block with a preset
            return (
                $assets->assetFunction(self::SHEET, false)
                . $assets->assetFunction(self::SCRIPT, false)
                . $assets->assetFunction(self::FORMS, false)
                . self::formTexts()
                . MotionSpec::assets()
            );
        } catch (\Throwable) {
            return ''; // no request/container (CLI, unit): markup still renders, tabs show every panel
        }
    }

    /** The lines a form shows when the server gave none: no connection, or an answer that is not the endpoint's. */
    private static function formTexts(): string
    {
        $texts = [];

        foreach (['done', 'failed', 'busy', 'sending'] as $key) {
            $texts[$key] = __('studio.forms.' . $key);
        }

        return (
            // A <template>, not a <script>: it lands inside the block, where authored markup holds no script.
            '<template data-lx-form-text>'
            . json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            . '</template>'
        );
    }
}
