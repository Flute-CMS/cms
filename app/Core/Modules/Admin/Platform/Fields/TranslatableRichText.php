<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

/**
 * Translatable rich text: language tabs over TipTap; falls back to RichText for a single language.
 */
class TranslatableRichText extends RichText
{
    protected $view = 'admin::partials.fields.translatable-richtext';
}
