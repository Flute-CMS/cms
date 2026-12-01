<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

/** The background picture token and its empty value, seeded into every skin (SkinEditor::CORE). */
final class SkinAxes
{
    public const IMAGE = 'background.image';

    public const DEFAULT_IMAGE = ['url' => '', 'fit' => 'cover', 'opacity' => 100];
}
