<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Field;

/**
 * Translatable text input: language tabs appear only when more than one language is available.
 */
class TranslatableInput extends Field
{
    protected $view = 'admin::partials.fields.translatable';

    protected $attributes = [
        'class' => 'input-wrapper',
        'type' => 'text',
        'name' => '',
        'value' => null,
        'placeholder' => null,
        'disabled' => false,
        'required' => false,
        'maxlength' => null,
    ];

    protected $inlineAttributes = [
        'autocomplete',
        'autofocus',
        'disabled',
        'maxlength',
        'name',
        'placeholder',
        'readonly',
        'required',
        'tabindex',
        'type',
        'value',
    ];

    public function type(string $type): self
    {
        return $this->set('type', $type);
    }

    public function placeholder(string $placeholder): self
    {
        return $this->set('placeholder', $placeholder);
    }

    public static function getLanguagesData(): array
    {
        $available = config('lang.available', []);
        if (count($available) < 2) {
            return [];
        }

        $result = [];
        foreach ($available as $code) {
            $result[] = [
                'code' => $code,
                'name' => __('langs.' . $code),
                'flag' => \Flute\Core\Localization\LocaleText::flag((string) $code) ?? '',
            ];
        }

        return $result;
    }
}
