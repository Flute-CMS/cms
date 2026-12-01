<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Field;

/**
 * Segmented control with icons, text and tooltips; can replace select or toggle fields.
 *
 * @method ButtonGroup accesskey($value = true)
 * @method ButtonGroup autofocus($value = true)
 * @method ButtonGroup disabled(bool $value = true)
 * @method ButtonGroup form(string $value)
 * @method ButtonGroup name(string $value = null)
 * @method ButtonGroup required(bool $value = true)
 * @method ButtonGroup tabindex($value = true)
 * @method ButtonGroup help(string $value = null)
 * @method ButtonGroup title(string $value = null)
 * @method ButtonGroup size(string $value = 'medium')
 * @method ButtonGroup color(string $value = 'primary')
 */
class ButtonGroup extends Field
{
    /**
     * @var string
     */
    protected $view = 'admin::partials.fields.buttongroup';

    /**
     * @var array
     */
    protected $attributes = [
        'class' => 'button-group',
        'value' => null,
        'options' => [],
        'size' => 'medium',
        'color' => 'primary',
        'fullWidth' => false,
        'yoyo' => false,
        'label' => null,
        'labelIcon' => null,
    ];

    /**
     * @var array
     */
    protected $inlineAttributes = [
        'accesskey',
        'autofocus',
        'disabled',
        'form',
        'name',
        'required',
        'tabindex',
    ];

    /**
     * Option shapes:
     * - Simple: ['value' => 'Label']
     * - With icon: ['value' => ['label' => 'Label', 'icon' => 'sl.linear.icon-name']]
     * - With tooltip: ['value' => ['label' => 'Label', 'tooltip' => 'Tooltip text']]
     * - Icon only: ['value' => ['icon' => 'sl.linear.icon-name', 'tooltip' => 'Tooltip']]
     * - Full: ['value' => ['label' => 'Label', 'icon' => 'sl.linear.icon-name', 'tooltip' => 'Tooltip']]
     */
    public function options(array $options): self
    {
        $normalizedOptions = [];

        foreach ($options as $value => $option) {
            if (is_string($option)) {
                $normalizedOptions[$value] = [
                    'label' => $option,
                    'icon' => null,
                    'tooltip' => null,
                ];
            } elseif (is_array($option)) {
                $normalizedOptions[$value] = [
                    'label' => $option['label'] ?? null,
                    'icon' => $option['icon'] ?? null,
                    'tooltip' => $option['tooltip'] ?? null,
                ];
            }
        }

        return $this->set('options', $normalizedOptions);
    }

    public function boolean(
        string $yesLabel = '',
        string $noLabel = '',
        ?string $yesIcon = 'sl.linear.check-circle',
        ?string $noIcon = 'sl.linear.close-circle',
    ): self {
        return $this->options([
            '1' => [
                'label' => $yesLabel ?: __('def.yes'),
                'icon' => $yesIcon,
            ],
            '0' => [
                'label' => $noLabel ?: __('def.no'),
                'icon' => $noIcon,
            ],
        ]);
    }

    public function size(string $size): self
    {
        return $this->set('size', $size);
    }

    public function color(string $color): self
    {
        return $this->set('color', $color);
    }

    public function fullWidth(bool $fullWidth = true): self
    {
        return $this->set('fullWidth', $fullWidth);
    }

    public function yoyo(): self
    {
        return $this->set('yoyo', true);
    }

    public function label(string $label, ?string $icon = null): self
    {
        $this->set('label', $label);

        if ($icon !== null) {
            $this->set('labelIcon', $icon);
        }

        return $this;
    }

    public function labelIcon(string $icon): self
    {
        return $this->set('labelIcon', $icon);
    }

    /**
     * @return $this
     */
    public function value(mixed $value): self
    {
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        return $this->set('value', (string) $value);
    }
}
