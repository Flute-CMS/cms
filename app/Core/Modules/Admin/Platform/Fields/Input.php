<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Concerns\Multipliable;
use Flute\Admin\Platform\Field;

class Input extends Field
{
    use Multipliable;

    /**
     * @var string
     */
    protected $view = 'admin::components.fields.input';

    /**
     * Default attributes value.
     * @var array
     */
    protected $attributes = [
        'class' => 'input-wrapper',
        'type' => 'text',
        'name' => '',
        'value' => null,
        'prefix' => '',
        'mask' => '',
        'readOnly' => false,
        'postPrefix' => false,
        'toggle' => true,
        'withoutBottom' => false,
        'filePond' => false,
        'filePondOptions' => [],
        'datalist' => [],
        'defaultFile' => null,
        'disabled' => false,
        'size' => 'medium',
        'placeholder' => null,
        'tooltip' => null,
        'multiple' => false,
        'iconPacks' => [],
    ];

    /**
     * @var array
     */
    protected $inlineAttributes = [
        'accept',
        'accesskey',
        'autocomplete',
        'autofocus',
        'checked',
        'disabled',
        'form',
        'formaction',
        'formenctype',
        'formmethod',
        'formnovalidate',
        'formtarget',
        'list',
        'max',
        'maxlength',
        'min',
        'minlength',
        'name',
        'pattern',
        'placeholder',
        'readonly',
        'required',
        'size',
        'src',
        'step',
        'tabindex',
        'type',
        'value',
        'mask',
        'inputmode',
        'multiple',
    ];

    public function __construct()
    {
        $this->addBeforeRender(function () {
            $mask = $this->get('mask');

            if (is_array($mask)) {
                $this->set('mask', json_encode($mask));
            }

            if (is_null($this->get('value')) && !$this->get('disableFromRequest')) {
                $this->set('value', $this->requestInput($this->get('name')));
            }
        });
    }

    public function type(string $type): self
    {
        return $this->set('type', $type);
    }

    public function name(string $name): self
    {
        return $this->set('name', $name);
    }

    public function disableFromRequest(): self
    {
        return $this->set('disableFromRequest', true);
    }

    public function value(mixed $value): self
    {
        return $this->set(
            'value',
            $this->get('disableFromRequest') ? $value : $this->requestInput($this->get('name'), $value),
        );
    }

    public function prefix(string $prefix): self
    {
        return $this->set('prefix', $prefix);
    }

    public function mask(mixed $mask): self
    {
        return $this->set('mask', $mask);
    }

    public function readOnly(bool $readOnly = true): self
    {
        return $this->set('readOnly', $readOnly);
    }

    public function postPrefix(mixed $postPrefix): self
    {
        return $this->set('postPrefix', $postPrefix);
    }

    public function toggle(bool $toggle = true): self
    {
        return $this->set('toggle', $toggle);
    }

    public function withoutBottom(bool $withoutBottom = true): self
    {
        return $this->set('withoutBottom', $withoutBottom);
    }

    public function filePond(bool $filePond = true): self
    {
        return $this->set('filePond', $filePond);
    }

    public function filePondOptions(array $options): self
    {
        return $this->set('filePondOptions', $options);
    }

    /**
     * Enables image cropping via Cropper.js modal on FilePond file inputs.
     *
     * @param float|null $aspectRatio Aspect ratio (e.g. 1 for square, 16/9 for landscape)
     * @param int|null $width Target output width in pixels
     * @param int|null $height Target output height in pixels
     * @param bool $round Show circular crop mask (for avatars)
     */
    public function crop(?float $aspectRatio = null, ?int $width = null, ?int $height = null, bool $round = false): self
    {
        if ($aspectRatio !== null) {
            $this->set('data-crop-aspect', (string) $aspectRatio);
        }

        if ($round) {
            $this->set('data-crop-round', 'true');
        }

        if ($width !== null) {
            $this->set('data-crop-width', (string) $width);
        }

        if ($height !== null) {
            $this->set('data-crop-height', (string) $height);
        }

        return $this;
    }

    public function datalist(array $datalist): self
    {
        if (!empty($datalist)) {
            $this->set('datalist', $datalist);
            $this->set('list', 'datalist-' . $this->get('name'));
        }

        return $this;
    }

    public function defaultFile(mixed $defaultFile): self
    {
        return $this->set('defaultFile', $defaultFile);
    }

    public function defaultFiles(array $files): self
    {
        $items = [];
        foreach ($files as $file) {
            $items[] = ['source' => $file];
        }
        $options = $this->get('filePondOptions') ?? [];
        $options['files'] = $items;

        return $this->filePondOptions($options);
    }

    public function set(string $key, $value = true): self
    {
        if (in_array($key, $this->inlineAttributes)) {
            $this->attributes[$key] = $value;
        } else {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    public function addClass(mixed $classes): self
    {
        if (is_array($classes)) {
            $classes = implode(' ', $classes);
        }

        $existing = $this->attributes['class'] ?? '';
        $this->attributes['class'] = trim($existing . ' ' . $classes);

        return $this;
    }

    public function disabled(bool $disabled = true): self
    {
        return $this->set('disabled', $disabled);
    }

    public function placeholder(string $placeholder): self
    {
        return $this->set('placeholder', $placeholder);
    }

    public function size(string $size): self
    {
        return $this->set('size', $size);
    }

    public function tooltip(string $tooltip): self
    {
        return $this->set('tooltip', $tooltip);
    }

    public function multiple(bool $multiple = true): self
    {
        return $this->set('multiple', $multiple);
    }

    public function iconPacks(array $packs): self
    {
        return $this->set('iconPacks', $packs);
    }

    protected function requestInput(string $name, mixed $default = null): mixed
    {
        return request()->input($name, $default);
    }
}
